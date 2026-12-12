<?php
declare(strict_types=1);
/**
 * Prova funcional dos essenciais do Core (2026-12-12) com SQLite
 * temporário: backup criar/conferir/restaurar/excluir/retenção/
 * importar, recuperar senha, 2FA TOTP + códigos de recuperação,
 * sessões revogáveis, trava de login, alertas do dashboard,
 * Documentação com busca e filtro de auditoria com busca.
 * Uso: php tests/core-essenciais.php   (sai 1 se algo falhar)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden');
}
require_once dirname(__DIR__) . '/lib.php';

$falhas = [];
function okCore(bool $cond, string $label, array &$falhas): void
{
    echo ($cond ? '  OK   ' : '  FALHA') . ' ' . $label . "\n";
    if (!$cond) $falhas[] = $label;
}

$tmpDb = sys_get_temp_dir() . '/pm-core-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$tmpDir = sys_get_temp_dir() . '/pm-core-bkp-' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0750, true);
$cfg = ['db_driver' => 'sqlite', 'sqlite_path' => $tmpDb, 'app_key' => bin2hex(random_bytes(32))];
$db = new LocalDbAdapter($cfg);
$db->execSchema((string)file_get_contents(dirname(__DIR__) . '/sql/schema_sqlite.sql'));
ensurePainelSchema($db);
ensurePainelSchema($db); // idempotente
$admin = ['id' => 1, 'name' => 'Admin Teste', 'email' => 'admin@teste.local', 'role' => 'super_admin'];
coreDbExec($db, 'INSERT INTO ext_users (id, name, email, password_hash, role, active) VALUES (1, ?, ?, ?, ?, 1)',
    'ssss', ['Admin Teste', 'admin@teste.local', password_hash('Senha@123', PASSWORD_DEFAULT), 'super_admin']);
coreDbExec($db, 'INSERT INTO ext_users (id, name, email, password_hash, role, active) VALUES (2, ?, ?, ?, ?, 1)',
    'ssss', ['Operador', 'op@teste.local', password_hash('Senha@123', PASSWORD_DEFAULT), 'operator']);
setSetting($db, 'app_name', 'Painel Teste');

// ---- Backup criar / conferir ----
$bkp = painelBackupCriar($db, $cfg, 'Backup de teste', $admin, 'manual', $tmpDir);
okCore(is_file($tmpDir . '/' . $bkp['file_name']), 'backup manual cria o .zip', $falhas);
okCore(($bkp['contagens']['ext_users'] ?? 0) === 2, 'backup leva as tabelas do Painel (usuários=2)', $falhas);
$check = painelBackupConferir($db, $cfg, $bkp['backup_uid'], $tmpDir);
okCore($check['ok'] && $check['restauravel'] && $check['kid_ok'], 'conferir: íntegro, restaurável, mesma app_key', $falhas);

// ZIP adulterado não confere
$zip = new ZipArchive();
$zip->open($tmpDir . '/' . $bkp['file_name']);
$zip->addFromString('snapshot-data.json', '{"backup_uid":"x"}');
$zip->close();
$checkRuim = painelBackupConferir($db, $cfg, $bkp['backup_uid'], $tmpDir);
okCore(!$checkRuim['ok'], 'conferir: ZIP adulterado é recusado (checksum)', $falhas);
$restoreRuim = painelBackupRestaurar($db, $cfg, $bkp['backup_uid'], $admin, $tmpDir);
okCore(!$restoreRuim['ok'], 'restaurar ZIP adulterado é recusado', $falhas);

// ---- Restaurar volta o estado e limpa sessões ----
$bkp2 = painelBackupCriar($db, $cfg, 'Ponto bom', $admin, 'manual', $tmpDir);
painelSessaoRegistrar($db, 1, 'sessao-antes', '10.0.0.1', 'Mozilla Chrome Android');
coreDbExec($db, "UPDATE ext_users SET name = 'Nome Mudado' WHERE id = 1");
setSetting($db, 'app_name', 'Mudou Depois');
coreDbExec($db, 'DELETE FROM ext_users WHERE id = 2');
$res = painelBackupRestaurar($db, $cfg, $bkp2['backup_uid'], $admin, $tmpDir);
okCore($res['ok'] && !empty($res['pre_restore_uid']), 'restaurar cria pré-restauração e conclui', $falhas);
$u1 = coreDbOne($db, 'SELECT name FROM ext_users WHERE id = 1');
$u2 = coreDbOne($db, 'SELECT id FROM ext_users WHERE id = 2');
okCore(($u1['name'] ?? '') === 'Admin Teste' && $u2 !== null, 'restaurar volta usuários ao ponto do backup', $falhas);
okCore(getSetting($db, 'app_name') === 'Painel Teste', 'restaurar volta configurações', $falhas);
okCore(painelSessoesDoUsuario($db, 1) === [], 'restaurar encerra todas as sessões', $falhas);
okCore(painelBackupLinha($db, $res['pre_restore_uid']) !== null, 'pré-restauração fica listado p/ desfazer', $falhas);

// Kid diferente bloqueia sem forçar
$cfgOutra = $cfg;
$cfgOutra['app_key'] = bin2hex(random_bytes(32));
$resKid = painelBackupRestaurar($db, $cfgOutra, $bkp2['backup_uid'], $admin, $tmpDir);
okCore(!$resKid['ok'] && str_contains($resKid['erro'], 'app_key'), 'restaurar de outro Painel bloqueia sem confirmação', $falhas);

// ---- Importar / excluir / retenção ----
$copia = $tmpDir . '/copia-baixada.zip';
copy($tmpDir . '/' . $bkp2['file_name'], $copia);
$imp = painelBackupImportar($db, $cfg, $copia, $admin, $tmpDir);
okCore($imp['ok'] && $imp['restauravel'] && $imp['backup_uid'] !== $bkp2['backup_uid'],
    'importar .zip baixado registra com UID novo', $falhas);
$impRuim = painelBackupImportar($db, $cfg, __FILE__, $admin, $tmpDir);
okCore(!$impRuim['ok'], 'importar arquivo que não é backup é recusado', $falhas);
$exc = painelBackupExcluir($db, $imp['backup_uid'], $admin, $tmpDir);
okCore($exc['ok'] && painelBackupLinha($db, $imp['backup_uid']) === null, 'excluir apaga registro e arquivo', $falhas);

setSetting($db, 'backup_retention_count', '2');
setSetting($db, 'backup_retention_days', '0');
for ($i = 0; $i < 3; $i++) {
    painelBackupCriar($db, $cfg, 'Retenção ' . $i, $admin, 'manual', $tmpDir);
}
$apagados = painelBackupAplicarRetencao($db, $admin, $tmpDir);
$totalDepois = (int)(coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_backups')['c'] ?? 0);
okCore($apagados !== [] && $totalDepois === 2, 'retenção mantém só os N mais recentes', $falhas);

// ---- Recuperar senha ----
$token = senhaResetCriar($db, 2, '10.0.0.2');
okCore(senhaResetValidar($db, $token) !== null, 'token de recuperação válido', $falhas);
okCore(senhaResetValidar($db, str_repeat('a', 64)) === null, 'token inventado é recusado', $falhas);
painelSessaoRegistrar($db, 2, 'sessao-op', '10.0.0.2', 'Mozilla');
$uso = senhaResetUsar($db, $token, 'NovaSenha@456');
$u2b = coreDbOne($db, 'SELECT password_hash FROM ext_users WHERE id = 2');
okCore($uso['ok'] && password_verify('NovaSenha@456', (string)$u2b['password_hash']), 'redefinir troca a senha', $falhas);
okCore(senhaResetValidar($db, $token) === null, 'token é de uso único', $falhas);
okCore(painelSessoesDoUsuario($db, 2) === [], 'redefinir senha encerra as sessões', $falhas);
$tokenVelho = senhaResetCriar($db, 2, '10.0.0.2');
coreDbExec($db, 'UPDATE ext_password_resets SET expires_at = ? WHERE token_hash = ?',
    'is', [time() - 10, hash('sha256', $tokenVelho)]);
okCore(senhaResetValidar($db, $tokenVelho) === null, 'token expirado é recusado', $falhas);

// ---- 2FA TOTP ----
$segredo = totpSegredoNovo();
$codigo = totpCodigo($segredo);
okCore(totpConferir($segredo, $codigo) > 0, 'TOTP: código do instante confere', $falhas);
okCore(totpConferir($segredo, '000000') === 0 || $codigo === '000000', 'TOTP: código errado é recusado', $falhas);
// Vetor RFC 4226: segredo "12345678901234567890", passo 0 -> 755224
$rfc = totpBase32Encode('12345678901234567890');
okCore(totpCodigo($rfc, 0) === '755224', 'TOTP: vetor RFC 4226 (passo 0 = 755224)', $falhas);
$codigos = totpAtivar($db, $cfg, 1, $segredo);
okCore(totpAtivo($db, 1) && count($codigos) === 8, 'ativar 2FA gera 8 códigos de recuperação', $falhas);
okCore(totpLoginConferir($db, $cfg, 1, totpCodigo($segredo)), 'login 2FA aceita código do app', $falhas);
okCore(!totpLoginConferir($db, $cfg, 1, totpCodigo($segredo)), 'login 2FA recusa reuso do mesmo código', $falhas);
okCore(totpLoginConferir($db, $cfg, 1, $codigos[0]), 'login 2FA aceita código de recuperação', $falhas);
okCore(!totpLoginConferir($db, $cfg, 1, $codigos[0]), 'código de recuperação é de uso único', $falhas);
okCore(totpRecuperacaoRestantes($db, 1) === 7, 'restam 7 códigos de recuperação', $falhas);
totpDesativar($db, 1);
okCore(!totpAtivo($db, 1) && totpRecuperacaoRestantes($db, 1) === 0, 'desativar 2FA limpa segredo e códigos', $falhas);

// ---- Sessões ----
painelSessaoRegistrar($db, 1, 'sessao-a', '10.0.0.1', 'Mozilla Chrome Android');
painelSessaoRegistrar($db, 1, 'sessao-b', '10.0.0.9', 'Mozilla Firefox Windows');
$sessoes = painelSessoesDoUsuario($db, 1, 'sessao-a');
okCore(count($sessoes) === 2 && !empty(array_filter($sessoes, static fn($x) => !empty($x['atual']))),
    'sessões listadas com a atual marcada', $falhas);
okCore(painelSessaoValida($db, 1, 'sessao-b', '10.0.0.9', ''), 'sessão ativa é válida', $falhas);
$n = painelSessoesRevogarOutras($db, 1, 'sessao-a');
okCore($n === 1 && !painelSessaoValida($db, 1, 'sessao-b', '10.0.0.9', ''),
    'encerrar as outras derruba a sessão revogada', $falhas);
okCore(painelSessaoValida($db, 1, 'sessao-legada', '10.0.0.1', ''),
    'sessão anterior ao recurso é registrada e segue válida', $falhas);

// ---- Trava de login ----
for ($i = 0; $i < 5; $i++) authTentativaRegistrar($db, 'admin@teste.local', '10.0.0.7', false);
okCore(authTentativasBloqueado($db, 'admin@teste.local', '10.0.0.7'), '5 falhas travam o login (15 min)', $falhas);
okCore(!authTentativasBloqueado($db, 'admin@teste.local', '10.0.0.8'), 'trava é por e-mail+IP', $falhas);
authTentativaRegistrar($db, 'admin@teste.local', '10.0.0.7', true);
okCore(!authTentativasBloqueado($db, 'admin@teste.local', '10.0.0.7'), 'login certo limpa as falhas', $falhas);

// ---- Alertas do dashboard ----
coreDbExec($db, "INSERT INTO ext_installations (name, url, status, last_test_status, last_tested_at)
    VALUES ('Base Caída', 'https://base.exemplo.com.br', 'Ativa', 'error', ?)", 's', [date('Y-m-d H:i:s')]);
ensureDdnsSchema($db);
coreDbExec($db, "INSERT INTO ext_ddns_hosts (nome, dominio, ativo, ultima_atualizacao, created_at)
    VALUES ('Loja', 'loja.exemplo.com.br', 1, ?, ?)", 'ss',
    [date('Y-m-d H:i:s', time() - 3 * 86400), date('Y-m-d H:i:s', time() - 10 * 86400)]);
coreDbExec($db, "UPDATE ext_backups SET created_at = ?", 's', [date('Y-m-d H:i:s', time() - 40 * 86400)]);
setSetting($db, 'github_remote_version', '99.0.0');
$alertas = painelAlertas($db, $cfg, $admin);
$titulos = implode(' | ', array_column($alertas, 'titulo'));
okCore(str_contains($titulos, 'Base offline'), 'alerta: base offline', $falhas);
okCore(str_contains($titulos, 'Backup velho'), 'alerta: backup velho', $falhas);
okCore(str_contains($titulos, 'DDNS parado'), 'alerta: DDNS parado', $falhas);
okCore(str_contains($titulos, 'disponível'), 'alerta: atualização do Painel disponível', $falhas);
okCore(array_reduce($alertas, static fn($c, $a) => $c && $a['url'] !== '' && $a['acao'] !== '', true),
    'todo alerta tem destino e ação', $falhas);
$alertasOp = painelAlertas($db, $cfg, ['role' => 'operator']);
okCore(!str_contains(implode(' | ', array_column($alertasOp, 'titulo')), 'Backup velho'),
    'operador não vê alerta administrativo de backup', $falhas);

// ---- Documentação ----
$busca = painelDocsBuscar($db, 'backup');
okCore($busca['total'] >= 1 && str_contains(mb_strtolower($busca['itens'][0]['titulo']), 'backup'),
    'docs: busca acha o guia de backup primeiro', $falhas);
$buscaAcento = painelDocsBuscar($db, 'restauracao');
okCore($buscaAcento['total'] >= 1, 'docs: busca ignora acento', $falhas);
$doc = painelDocsObter($db, 'guia-seguranca');
okCore($doc !== null && str_contains($doc['conteudo'], '2FA'), 'docs: guia de segurança abre', $falhas);
okCore(painelDocsObter($db, 'doc-../../config') === null, 'docs: slug com caminho é recusado', $falhas);
$html = painelDocsRenderMd("# Título\n\n- item **forte** e `codigo`\n\n<script>alert(1)</script>");
okCore(str_contains($html, '<strong>forte</strong>') && !str_contains($html, '<script>'),
    'docs: markdown renderiza sem deixar HTML passar', $falhas);

// ---- Auditoria: filtro com busca ----
recordAudit($db, 'INFO', 'backup', 'backup.manual', 'Backup manual de prova', $admin);
[, $where, $types, $params] = auditoriaFiltro(['busca' => 'prova', 'nivel' => 'INFO']);
$achados = coreDbAll($db, 'SELECT id FROM ext_audit_logs' . $where, $types, $params);
okCore(count($achados) === 1, 'auditoria: filtro por busca + nível', $falhas);

// ---- Permissões novas no deploy (seedFrom) ----
$permAprovar = modulePermissionsNormalize(['permissions' => [[
    'code' => 'pmPedidosAprovar', 'label' => 'Aprovar', 'seedFrom' => 'pmPedidos',
    'defaultProfiles' => ['admin', 'caixa'],
]]])[0];
okCore(modulePermissionSeedMatches($permAprovar, ['vendedor'], ['pmPedidos' => '1']),
    'seedFrom: grupo personalizado que ja tinha o acesso geral ganha a acao nova', $falhas);
okCore(!modulePermissionSeedMatches($permAprovar, ['vendedor'], []),
    'seedFrom: grupo novo/sem origem segue so o perfil padrao (vendedor nao aprova)', $falhas);
okCore(modulePermissionSeedMatches($permAprovar, ['admin'], []),
    'seedFrom: admin sempre ganha (nunca tranca)', $falhas);
$permRuim = modulePermissionsNormalize(['permissions' => [[
    'code' => 'pmTeste', 'seedFrom' => 'pmTeste', 'defaultProfiles' => [],
]]])[0];
okCore($permRuim['seedFrom'] === '' && in_array('admin', $permRuim['defaultProfiles'], true),
    'seedFrom invalido/igual ao codigo e descartado; admin forcado no padrao', $falhas);

@unlink($tmpDb);
foreach (glob($tmpDir . '/*') ?: [] as $f) @unlink($f);
@rmdir($tmpDir);

echo "\n";
if ($falhas !== []) {
    echo 'RESULTADO core-essenciais: ' . count($falhas) . " falha(s)\n";
    exit(1);
}
echo "RESULTADO core-essenciais: tudo OK\n";
