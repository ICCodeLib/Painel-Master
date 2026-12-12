<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Relogio_clima — Módulo Extra Relógio & Previsão do Tempo (v1.0.1 · MIT)
 * Sem item no menu Extras e sem tela própria ("extraMenu": false no
 * manifesto): o widget vive na topbar, as preferências ficam em
 * Extras -> Configurações do Painel (central do Core) e a rota
 * /index.php/relogio_clima só existe por compatibilidade,
 * redirecionando para a central. A rota de dados do widget é
 * /index.php/relogio_clima/clima.
 */
class Relogio_clima extends MY_Controller
{
    public $data = [];
    private $cfgFile;

    public function __construct()
    {
        // MY_Controller valida a sessao, carrega as configuracoes e, no
        // MapOS v6, confere a rota no mapa de permissoes. A rota deste
        // modulo e registrada nesse mapa pelo patch do manifesto
        // (patch_relogio_permissao_rota), aplicado pelo Painel Master.
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->cfgFile = APPPATH . 'cache/pm_relogio_clima.json';
    }

    private function readCfg()
    {
        $def = [
            'showSeconds' => false,
            'showDate' => false,
            'showWeather' => true,
            'timezone' => 'America/Sao_Paulo',
        ];
        if (is_file($this->cfgFile)) {
            $p = json_decode((string)@file_get_contents($this->cfgFile), true);
            if (is_array($p)) {
                return array_merge($def, $p);
            }
        }
        return $def;
    }

    /**
     * Compatibilidade: a antiga tela de preferências não existe mais.
     * Qualquer acesso (GET ou POST de página antiga em cache) vai para
     * a central de configurações, já na seção deste módulo; nada é
     * gravado fora da central/Painel.
     */
    public function index()
    {
        redirect('painel_configuracoes?modulo=mapos-topbar-relogio');
    }

    private function httpGetJson($url)
    {
        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'PainelMaster-Relogio/2.2']);
            $raw = curl_exec($ch);
        }
        if ($raw === false || $raw === '') {
            $ctx = stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: PainelMaster-Relogio/2.2\r\n"]]);
            $raw = @file_get_contents($url, false, $ctx);
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : null;
    }

    /**
     * Clima via servidor: o MapOS v6 bloqueia fetch externo no navegador
     * (CSP connect-src 'self') e a geolocalizacao (Permissions-Policy
     * geolocation=()). Entao o navegador chama esta rota (mesma origem) e
     * o servidor resolve a regiao pelo IP do cliente e consulta o
     * Open-Meteo, com cache de 15 minutos por regiao.
     */
    public function clima()
    {
        $cfg = $this->readCfg();
        $lat = isset($_GET['lat']) ? (float)$_GET['lat'] : null;
        $lon = isset($_GET['lon']) ? (float)$_GET['lon'] : null;
        $city = trim((string)($cfg['defaultCity'] ?? ''));
        $source = 'Padrao';
        if ($lat === null || $lon === null || ($lat === 0.0 && $lon === 0.0)) {
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $geo = null;
            if ($ip !== '' && !in_array($ip, ['127.0.0.1', '::1'], true)) {
                $geo = $this->httpGetJson('https://ipwho.is/' . rawurlencode($ip));
            }
            if ($geo && !empty($geo['success']) && isset($geo['latitude'], $geo['longitude'])) {
                $lat = (float)$geo['latitude'];
                $lon = (float)$geo['longitude'];
                $city = (string)($geo['city'] ?? $geo['region'] ?? $city);
                $source = 'IP';
            } elseif (!empty($cfg['defaultLat']) && !empty($cfg['defaultLon'])) {
                $lat = (float)$cfg['defaultLat'];
                $lon = (float)$cfg['defaultLon'];
                $source = 'Configurada';
            } else {
                $lat = -23.5505;
                $lon = -46.6333;
                $city = $city !== '' ? $city : 'Sao Paulo';
            }
        } else {
            $source = 'GPS';
            $rev = $this->httpGetJson('https://nominatim.openstreetmap.org/reverse?format=json&zoom=10&lat=' . $lat . '&lon=' . $lon);
            $addr = is_array($rev['address'] ?? null) ? $rev['address'] : [];
            $city = (string)($addr['city'] ?? $addr['town'] ?? $addr['village'] ?? $addr['municipality'] ?? $addr['state'] ?? 'Sua regiao');
        }

        $cacheFile = APPPATH . 'cache/pm_relogio_clima_' . md5(round($lat, 2) . ',' . round($lon, 2)) . '.json';
        if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 900) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['temp'])) {
                $cached['city'] = $city !== '' ? $city : ($cached['city'] ?? 'Sua regiao');
                $cached['source'] = $source;
                return $this->output->set_content_type('application/json')->set_output(json_encode($cached));
            }
        }

        $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . $lat . '&longitude=' . $lon
            . '&current=temperature_2m,apparent_temperature,relative_humidity_2m,weather_code'
            . '&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max,sunrise,sunset,uv_index_max,wind_speed_10m_max'
            . '&hourly=temperature_2m,precipitation_probability,weather_code&timezone=auto&forecast_days=2';
        $res = $this->httpGetJson($url);
        if (!$res || !isset($res['current']['temperature_2m'])) {
            return $this->output->set_status_header(502)->set_content_type('application/json')
                ->set_output(json_encode(['erro' => 'Previsao indisponivel no momento.']));
        }
        $payload = [
            'city' => $city !== '' ? $city : 'Sua regiao',
            'source' => $source,
            'temp' => $res['current']['temperature_2m'],
            'feels' => $res['current']['apparent_temperature'] ?? $res['current']['temperature_2m'],
            'humidity' => $res['current']['relative_humidity_2m'] ?? 0,
            'code' => $res['current']['weather_code'] ?? 0,
            'min' => $res['daily']['temperature_2m_min'][0] ?? $res['current']['temperature_2m'],
            'max' => $res['daily']['temperature_2m_max'][0] ?? $res['current']['temperature_2m'],
            'rainChance' => $res['daily']['precipitation_probability_max'][0] ?? 0,
            'sunrise' => isset($res['daily']['sunrise'][0]) ? substr((string)$res['daily']['sunrise'][0], 11, 5) : null,
            'sunset' => isset($res['daily']['sunset'][0]) ? substr((string)$res['daily']['sunset'][0], 11, 5) : null,
            'uvMax' => $res['daily']['uv_index_max'][0] ?? null,
            'windMax' => $res['daily']['wind_speed_10m_max'][0] ?? null,
            'hourly' => [],
        ];
        $nowHour = date('Y-m-d\\TH:00');
        foreach ((array)($res['hourly']['time'] ?? []) as $i => $hora) {
            if ((string)$hora < $nowHour) continue;
            $payload['hourly'][] = [
                'hora' => substr((string)$hora, 11, 5),
                'temp' => $res['hourly']['temperature_2m'][$i] ?? null,
                'chuva' => $res['hourly']['precipitation_probability'][$i] ?? 0,
                'code' => $res['hourly']['weather_code'][$i] ?? 0,
            ];
            if (count($payload['hourly']) >= 8) break;
        }
        if (!is_dir(dirname($cacheFile))) {
            @mkdir(dirname($cacheFile), 0750, true);
        }
        @file_put_contents($cacheFile, json_encode($payload), LOCK_EX);
        return $this->output->set_content_type('application/json')->set_output(json_encode($payload));
    }
}
