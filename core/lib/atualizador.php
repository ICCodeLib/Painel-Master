<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: atualizador (1.7.3m)
 * App Windows "Painel-Atualizador.exe" conversa com o Painel por
 * index.php?api=atualizador&route=... (hospedagem pode não servir
 * /api/). Cada local (loja, caixa, escritório) tem token próprio,
 * criado pelo admin em Administração e guardado só como hash;
 * revogar corta o acesso na hora. O app nunca usa senha do Painel.
 * Pacotes p/ baixar: os .exe que já vão dentro dos módulos do
 * catálogo (storage/modules/<slug>.zip), com SHA-256 p/ conferir.
 * Licença: MIT
 */

function ensureAtualizadorSchema(LocalDbAdapter $db): void
{
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_atualizador_locais (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL DEFAULT '',
            token_hash TEXT NOT NULL DEFAULT '',
            ativo INTEGER NOT NULL DEFAULT 1,
            versao_app TEXT NOT NULL DEFAULT '',
            ultimo_acesso TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_atualizador_locais (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(120) NOT NULL DEFAULT '',
            token_hash VARCHAR(128) NOT NULL DEFAULT '',
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            versao_app VARCHAR(40) NOT NULL DEFAULT '',
            ultimo_acesso DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/** Cria local e devolve [id, token em claro] — token só aparece agora. */
function atualizadorCriarLocal(LocalDbAdapter $db, string $nome): array
{
    ensureAtualizadorSchema($db);
    $nome = trim($nome) !== '' ? trim($nome) : 'Local';
    $token = 'pma_' . bin2hex(random_bytes(24));
    $st = $db->prepare('INSERT INTO ext_atualizador_locais (nome, token_hash) VALUES (?, ?)');
    $tokenHash = hash('sha256', $token);
    $st->bind_param('ss', $nome, $tokenHash);
    $st->execute();
    return [(int)$db->lastInsertId(), $token];
}

function atualizadorLocais(LocalDbAdapter $db): array
{
    ensureAtualizadorSchema($db);
    try {
        return $db->query('SELECT id, nome, ativo, versao_app, ultimo_acesso, created_at
            FROM ext_atualizador_locais ORDER BY nome, id')->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function atualizadorRevogarLocal(LocalDbAdapter $db, int $id): void
{
    ensureAtualizadorSchema($db);
    $st = $db->prepare('UPDATE ext_atualizador_locais SET ativo = 0, token_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $vazio = '';
    $st->bind_param('si', $vazio, $id);
    $st->execute();
}

/** Confere o token do local; devolve a linha ou null. */
function atualizadorAutenticar(LocalDbAdapter $db, string $token, string $versaoApp = ''): ?array
{
    ensureAtualizadorSchema($db);
    $token = trim($token);
    if ($token === '' || strlen($token) > 200) {
        return null;
    }
    $st = $db->prepare('SELECT * FROM ext_atualizador_locais WHERE token_hash = ? AND ativo = 1 LIMIT 1');
    $hash = hash('sha256', $token);
    $st->bind_param('s', $hash);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row) {
        return null;
    }
    try {
        $up = $db->prepare('UPDATE ext_atualizador_locais SET ultimo_acesso = CURRENT_TIMESTAMP, versao_app = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $id = (int)$row['id'];
        $up->bind_param('si', $versaoApp, $id);
        $up->execute();
    } catch (Throwable $e) {
    }
    return $row;
}

/**
 * Pacotes .exe dentro dos módulos do catálogo.
 * id opaco = slug + caminho dentro do zip, codificado.
 */
function atualizadorPacotes(LocalDbAdapter $db): array
{
    $pacotes = [];
    $modulos = [];
    try {
        foreach ($db->query('SELECT slug, name, version FROM ext_modules ORDER BY name')->fetch_all(MYSQLI_ASSOC) as $r) {
            $modulos[(string)$r['slug']] = $r;
        }
    } catch (Throwable $e) {
    }
    $dir = dirname(__DIR__) . '/storage/modules';
    foreach (glob($dir . '/*.zip') ?: [] as $zipPath) {
        $slug = basename($zipPath, '.zip');
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            continue;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if (!str_ends_with(strtolower($nome), '.exe')) {
                continue;
            }
            $bin = $zip->getFromIndex($i);
            if ($bin === false || $bin === '') {
                continue;
            }
            $arquivo = basename($nome);
            // Mesmo .exe em dois módulos: fica o do módulo mais novo
            // (ordem do catálogo); não duplica na lista do app.
            if (isset($pacotes[$arquivo])) {
                continue;
            }
            $pacotes[$arquivo] = [
                'id' => rtrim(strtr(base64_encode($slug . '|' . $nome), '+/', '-_'), '='),
                'nome' => $arquivo,
                'arquivo' => $arquivo,
                'modulo' => (string)($modulos[$slug]['name'] ?? $slug),
                'versao' => (string)($modulos[$slug]['version'] ?? ''),
                'sha256' => hash('sha256', $bin),
                'tamanho' => strlen($bin),
            ];
        }
        $zip->close();
    }
    // O próprio atualizador, se o .exe estiver no pacote do Painel.
    $proprio = dirname(__DIR__) . '/assets/atualizador/Painel-Atualizador.exe';
    if (is_file($proprio)) {
        $pacotes['Painel-Atualizador.exe'] = [
            'id' => 'proprio',
            'nome' => 'Painel-Atualizador.exe',
            'arquivo' => 'Painel-Atualizador.exe',
            'modulo' => 'Painel Master',
            'versao' => PAINEL_MASTER_VERSION,
            'sha256' => (string)hash_file('sha256', $proprio),
            'tamanho' => (int)filesize($proprio),
        ];
    }
    $lista = array_values($pacotes);
    usort($lista, static fn(array $a, array $b): int => strcmp($a['arquivo'], $b['arquivo']));
    return $lista;
}

/** Baixa um pacote pelo id opaco; devolve [arquivo, binário] ou null. */
function atualizadorBaixarPacote(string $id): ?array
{
    if ($id === 'proprio') {
        $proprio = dirname(__DIR__) . '/assets/atualizador/Painel-Atualizador.exe';
        if (!is_file($proprio)) {
            return null;
        }
        return ['Painel-Atualizador.exe', (string)file_get_contents($proprio)];
    }
    $cru = base64_decode(strtr($id, '-_', '+/'), true);
    if ($cru === false || !str_contains($cru, '|')) {
        return null;
    }
    [$slug, $nome] = explode('|', $cru, 2);
    if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)
        || str_contains($nome, '..') || !str_ends_with(strtolower($nome), '.exe')) {
        return null;
    }
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    if (!is_file($zipPath)) {
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return null;
    }
    $bin = $zip->getFromName($nome);
    $zip->close();
    if ($bin === false || $bin === '') {
        return null;
    }
    return [basename($nome), $bin];
}

/** O que o app mostra na tela principal. */
function atualizadorConfig(LocalDbAdapter $db, array $local): array
{
    $modulos = [];
    try {
        foreach ($db->query('SELECT slug, name, version FROM ext_modules ORDER BY name')->fetch_all(MYSQLI_ASSOC) as $r) {
            $modulos[] = [
                'slug' => (string)$r['slug'],
                'nome' => (string)$r['name'],
                'versao' => (string)$r['version'],
            ];
        }
    } catch (Throwable $e) {
    }
    return [
        'ok' => true,
        'local' => ['nome' => (string)($local['nome'] ?? '')],
        'painel' => ['id' => painelIdUnico($db), 'versao' => PAINEL_MASTER_VERSION],
        'modulos' => $modulos,
        'pacotes' => atualizadorPacotes($db),
        'atualizado_em' => date('c'),
    ];
}
