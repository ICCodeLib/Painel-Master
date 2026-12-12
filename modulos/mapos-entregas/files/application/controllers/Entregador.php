<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller PÚBLICO: Entregador — rota curta do app do entregador.
 * Autor: Edgar Meireles · MIT.
 *
 * A pasta física é /entregador, mas o controller do app é
 * Entregador_app. Sem rewrite na pasta (mod_rewrite desligado,
 * AllowOverride restrito, nginx/LiteSpeed sem .htaccess ou pasta
 * não gravada no deploy), /entregador e /entregador/ajax_* caem no
 * roteador da base procurando um controller "Entregador" — que não
 * existia, e a resposta era o 404 da base. Este atalho (mesmo
 * padrão do Tv da TV Corporativa) herda tudo do Entregador_app:
 * /entregador, /entregador/ajax_* e /index.php/entregador/ajax_*
 * funcionam com ou sem rewrite e com ou sem a pasta física.
 * Fora do permissions_map: a autenticação é do entregador,
 * validada no Painel (rotas entregas/app/*).
 */
require_once APPPATH . 'controllers/Entregador_app.php';

class Entregador extends Entregador_app
{
}
