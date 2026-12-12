<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller PÚBLICO: Tv — URL amigável da TV Corporativa (v1.5.0, MIT)
 * Autor: Edgar Meireles.
 *
 * Atalho curto e fácil de digitar na TV/navegador:
 *   /tv              página só-TV (pede PIN/código/QR de vínculo)
 *   /tv/<codigo>     mesma página já com o código do dispositivo
 * Sem rewrite no servidor, /index.php/tv e /index.php/tv/<codigo>
 * funcionam igual (roteamento padrão do CodeIgniter). Não colide com
 * controller nativo da base (não existe Tv nativo) e fica fora do
 * permissions_map, como o Tv_exibir do qual herda tudo: a
 * autenticação continua sendo do dispositivo, validada no Painel.
 */
require_once APPPATH . 'controllers/Tv_exibir.php';

class Tv extends Tv_exibir
{
    public function _remap($method, $params = [])
    {
        $method = (string)$method;
        if ((strpos($method, 'ajax_') === 0 || $method === 'asset_js') && method_exists($this, $method)) {
            return $this->$method(...$params);
        }
        if ($method !== 'index' && $method !== '') {
            // /tv/<codigo>: pré-preenche o código do dispositivo.
            $_GET['codigo'] = strtoupper($method);
        }
        return $this->index();
    }
}
