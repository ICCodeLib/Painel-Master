<?php
declare(strict_types=1);
/**
 * Prova focada do rastreamento em tempo real do entregador
 * (entregas/app/posicao, entregas/mapa, entregas/rota_historico e
 * rastreio público): helpers puros + padrões/clamps de config.
 * O fluxo com banco da base (envio/mapa/link) é provado no ambiente
 * de teste (MariaDB + MapOS), pois as tabelas são MySQL da base.
 * Uso: php tests/entregas-rastreio.php   (sai 1 se algo falhar)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden');
}
require_once dirname(__DIR__) . '/lib.php';

$falhas = [];
function okRastreio(bool $cond, string $label, array &$falhas): void
{
    echo ($cond ? '  OK   ' : '  FALHA') . ' ' . $label . "\n";
    if (!$cond) $falhas[] = $label;
}

// ---- Config: padrões e limites ----
$padrao = entregasConfigRastreio([]);
okRastreio($padrao === ['rastreio_tempo_real' => true,
    'rastreio_intervalo_seg' => 20, 'rastreio_alerta_seg' => 120,
    'rastreio_historico_dias' => 30], 'config: padrões (ligado, 20s, alerta 120s, 30 dias)', $falhas);
$clamp = entregasConfigRastreio(['rastreio_tempo_real' => false,
    'rastreio_intervalo_seg' => 5, 'rastreio_alerta_seg' => 5000,
    'rastreio_historico_dias' => 0]);
okRastreio($clamp['rastreio_tempo_real'] === false
    && $clamp['rastreio_intervalo_seg'] === 10
    && $clamp['rastreio_alerta_seg'] === 900
    && $clamp['rastreio_historico_dias'] === 30,
    'config: limites (intervalo mín. 10, alerta máx. 900, histórico 0 volta ao padrão)', $falhas);
$clamp2 = entregasConfigRastreio(['rastreio_intervalo_seg' => 999,
    'rastreio_alerta_seg' => 10, 'rastreio_historico_dias' => 90]);
okRastreio($clamp2['rastreio_intervalo_seg'] === 120
    && $clamp2['rastreio_alerta_seg'] === 60
    && $clamp2['rastreio_historico_dias'] === 90,
    'config: limites (intervalo máx. 120, alerta mín. 60)', $falhas);

// Padrões também pela entregasConfig (central sem módulo semeado).
$tmpDb = sys_get_temp_dir() . '/pm-rastreio-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$cfg = ['db_driver' => 'sqlite', 'sqlite_path' => $tmpDb,
    'app_key' => bin2hex(random_bytes(32))];
$db = new LocalDbAdapter($cfg);
$db->execSchema((string)file_get_contents(dirname(__DIR__) . '/sql/schema_sqlite.sql'));
ensurePainelSchema($db);
$config = entregasConfig($db, ['id' => 1], ['module_slug' => 'mapos-entregas']);
okRastreio($config['rastreio_tempo_real'] === true
    && $config['rastreio_intervalo_seg'] === 20
    && $config['rastreio_alerta_seg'] === 120
    && $config['rastreio_historico_dias'] === 30,
    'entregasConfig: padrões de rastreio presentes', $falhas);
@unlink($tmpDb);

// ---- Coordenadas e números do GPS ----
okRastreio(entregasCoordenadaValida('-23,5505', -90, 90) === -23.5505,
    'coordenada: vírgula decimal aceita', $falhas);
okRastreio(entregasCoordenadaValida(91, -90, 90) === null
    && entregasCoordenadaValida('abc', -180, 180) === null
    && entregasCoordenadaValida(null, -90, 90) === null
    && entregasCoordenadaValida(true, -90, 90) === null,
    'coordenada: fora da faixa/texto/ausente recusados', $falhas);
okRastreio(entregasRastreioNumero(150, 0, 100) === 100.0
    && entregasRastreioNumero('', 0, 100) === null
    && entregasRastreioNumero('x', 0, 100) === null,
    'número GPS: clamp e inválido vira null (bateria)', $falhas);

// ---- Sinal do mapa ----
okRastreio(entregasRastreioSinal(30, 120) === 'ok'
    && entregasRastreioSinal(120, 120) === 'ok'
    && entregasRastreioSinal(121, 120) === 'atrasado'
    && entregasRastreioSinal(360, 120) === 'atrasado'
    && entregasRastreioSinal(361, 120) === 'sem_sinal'
    && entregasRastreioSinal(null, 120) === 'sem_sinal',
    'sinal: ok até alerta, atrasado até 3x, sem_sinal depois/sem posição', $falhas);

// ---- Throttle de bateria (<10s e <15m ignora) ----
$agora = strtotime('2026-12-12 10:00:00');
$ultima = ['latitude' => -23.5505, 'longitude' => -46.6333,
    'registrado_em' => '2026-12-12 09:59:55'];
okRastreio(entregasRastreioIgnorar($ultima, -23.55051, -46.63331, $agora),
    'throttle: 5s e ~1m ignora sem gravar', $falhas);
okRastreio(!entregasRastreioIgnorar($ultima, -23.5495, -46.6333, $agora),
    'throttle: moveu ~111m grava mesmo em 5s', $falhas);
okRastreio(!entregasRastreioIgnorar($ultima, -23.55051, -46.63331, $agora + 10),
    'throttle: 15s depois grava mesmo parado', $falhas);
okRastreio(!entregasRastreioIgnorar(null, -23.5505, -46.6333, $agora),
    'throttle: primeiro ponto sempre grava', $falhas);

// ---- Downsample do histórico ----
$pontos = [];
for ($i = 0; $i < 1000; $i++) $pontos[] = ['n' => $i];
$resumo = entregasRastreioDownsample($pontos, 300);
okRastreio(count($resumo) === 300 && $resumo[0]['n'] === 0
    && $resumo[299]['n'] === 999,
    'downsample: 1000 -> 300 mantendo primeiro/último', $falhas);
okRastreio(entregasRastreioDownsample([1, 2], 300) === [1, 2],
    'downsample: poucos pontos intactos', $falhas);

// ---- Distância e andamento público ----
okRastreio(abs(entregasDistanciaMetros(-23.5505, -46.6333, -23.5495, -46.6333) - 111.2) < 1,
    'distância: 0,001 grau de latitude ~111m', $falhas);
okRastreio(entregasRastreioAndamento('a_caminho', 2.34) === 'Entregador a caminho, a cerca de 2,3 km.'
    && entregasRastreioAndamento('a_caminho', 0.2) === 'Entregador chegando.'
    && entregasRastreioAndamento('a_caminho', null) === 'Entregador a caminho.'
    && entregasRastreioAndamento('entregue', null) === 'Entrega concluída.'
    && entregasRastreioAndamento('atribuida', null) === 'Preparando seu pedido.',
    'andamento: texto curto por status/distância', $falhas);

// ---- Rotas registradas no dispatch ----
$src = (string)file_get_contents(dirname(__DIR__) . '/lib/entregas.php');
foreach (["'entregas/app/posicao' => ['POST']", "'entregas/mapa' => ['GET']",
          "'entregas/rota_historico' => ['GET']",
          'entregas_posicoes', 'ultima_posicao_em'] as $trecho) {
    okRastreio(str_contains($src, $trecho), 'dispatch/schema contém ' . $trecho, $falhas);
}

echo $falhas === [] ? "RESULTADO: tudo OK\n"
    : 'RESULTADO: ' . count($falhas) . " falha(s)\n";
exit($falhas === [] ? 0 : 1);
