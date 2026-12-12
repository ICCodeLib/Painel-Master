<?php
/**
 * Auto-Instalador MySQLi + Patch Seguro de Código-Fonte MapOS
 * Módulo: Relógio & Previsão do Tempo — Barra Superior MapOS (mapos-topbar-relogio) v1.0.1
 * Licença: MIT
 *
 * Antes de criar tabelas ou inserir blocos no código-fonte do MapOS
 * (ex.: application/views/tema/topo.php), este instalador grava
 * automaticamente um backup íntegro dos arquivos originais.
 */

declare(strict_types=1);

class MaposModuleAutoInstaller {
    private mysqli $conn;
    private string $maposRoot;
    private string $backupDir;
    private string $startMarker = '<!-- MAPOS_MODULE:mapos-topbar-relogio:START -->';
    private string $endMarker = '<!-- MAPOS_MODULE:mapos-topbar-relogio:END -->';

    public function __construct(mysqli $conn, string $maposRoot) {
        $this->conn = $conn;
        $this->maposRoot = rtrim($maposRoot, '/');
        $this->backupDir = $this->maposRoot . '/application/backups/modules/mapos-topbar-relogio_' . date('Ymd_His');
    }

    public function backupOriginalFiles(array $relativePaths): string {
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0750, true);
        }
        foreach ($relativePaths as $rel) {
            $cleanRel = ltrim(str_replace('..', '', $rel), '/');
            $source = $this->maposRoot . '/' . $cleanRel;
            if (is_file($source)) {
                $dest = $this->backupDir . '/' . $cleanRel;
                if (!is_dir(dirname($dest))) {
                    mkdir(dirname($dest), 0750, true);
                }
                copy($source, $dest);
            }
        }
        return $this->backupDir;
    }

    public function runMigrations(): bool {
        $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS `app_topbar_relogio_prefs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
  `show_seconds` TINYINT(1) NOT NULL DEFAULT 1,
  `show_date` TINYINT(1) NOT NULL DEFAULT 1,
  `show_weather` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `app_topbar_relogio_prefs` (`id`, `timezone`, `show_seconds`, `show_date`, `show_weather`)
VALUES (1, 'America/Sao_Paulo', 1, 1, 1);
SQL;
        if (trim($sql) === '') {
            return true;
        }
        if (!$this->conn->multi_query($sql)) {
            return false;
        }
        while ($this->conn->more_results() && $this->conn->next_result()) {
            // drain all result sets
        }
        return true;
    }

    private function resolveTargetFile(string $primary, array $fallbacks = []): ?string {
        $candidates = array_merge([$primary], $fallbacks);
        foreach ($candidates as $cand) {
            $clean = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$cand), '/');
            if ($clean === '') continue;
            $full = $this->maposRoot . '/' . $clean;
            if (is_file($full)) {
                return $clean;
            }
            $dir = dirname($full);
            $base = strtolower(basename($full));
            if (is_dir($dir)) {
                foreach (@scandir($dir) ?: [] as $entry) {
                    if (strtolower($entry) === $base && is_file($dir . '/' . $entry)) {
                        $relDir = trim(dirname($clean), './');
                        return ($relDir !== '' ? $relDir . '/' : '') . $entry;
                    }
                }
            }
        }
        return null;
    }

    public function applyCodePatches(array $patches): array {
        $patched = [];
        $flagPath = $this->maposRoot . '/application/cache/mapos_module_mapos-topbar-relogio.disabled';
        if (is_file($flagPath)) {
            @unlink($flagPath);
        }
        foreach ($patches as $patch) {
            $resolvedRel = $this->resolveTargetFile((string)$patch['targetFile'], $patch['fallbackFiles'] ?? []);
            if ($resolvedRel === null) {
                continue;
            }
            $fullPath = $this->maposRoot . '/' . $resolvedRel;
            if (!is_file($fullPath) || !is_writable($fullPath)) {
                continue;
            }
            $content = (string)file_get_contents($fullPath);
            $snippet = (string)base64_decode($patch['snippetB64'], true);
            if (($patch['patchType'] ?? '') === 'php_config') {
                // Codigo PHP puro dentro de arquivo de configuracao: sem o
                // bloco HTML fail-safe, que quebraria a sintaxe do array.
                $pattern = '/^[ \t]*(?:\/\/[ \t]*)?' . preg_quote($this->startMarker, '/') . '.*?' . preg_quote($this->endMarker, '/') . '[ \t]*\r?\n?/ms';
                $content = (string)preg_replace($pattern, '', $content);
                if (($patch['anchor'] ?? '') === '' || strpos($content, $patch['anchor']) === false) {
                    continue;
                }
                $block = '// ' . $this->startMarker . "\n" . trim($snippet) . "\n" . '// ' . $this->endMarker;
                $content = str_replace($patch['anchor'], $patch['anchor'] . "\n" . $block, $content);
                if (function_exists('token_get_all') && defined('TOKEN_PARSE')) {
                    try {
                        token_get_all($content, TOKEN_PARSE);
                    } catch (Throwable $e) {
                        continue;
                    }
                }
                file_put_contents($fullPath, $content);
                $patched[] = $resolvedRel;
                continue;
            }
            $guardOpen = "<?php /* Fail-safe MapOS v2.0: desativa silenciosamente sem erro se o MapOS atualizar */ if (!defined('APPPATH') || !is_file(APPPATH . 'cache/mapos_module_mapos-topbar-relogio.disabled')) { try { ?>";
            $guardClose = '<?php } catch (\\Throwable $__pmErr) { if (defined(\'APPPATH\')) @file_put_contents(APPPATH . \'cache/mapos_module_mapos-topbar-relogio.disabled\', date(\'c\') . \' \' . $__pmErr->getMessage()); } } ?>';
            $guardedSnippet = $guardOpen . "\n" . $snippet . "\n" . $guardClose;
            $block = strpos($snippet, $this->startMarker) !== false
                ? $guardOpen . "\n" . $snippet . "\n" . $guardClose
                : $this->startMarker . "\n" . $guardedSnippet . "\n" . $this->endMarker;

            // Remove previous version of this module block before re-applying (idempotent updates)
            $pattern = '/' . preg_quote($this->startMarker, '/') . '.*?' . preg_quote($this->endMarker, '/') . '/s';
            $content = (string)preg_replace($pattern, '', $content);

            if ($patch['anchor'] !== '' && strpos($content, $patch['anchor']) !== false) {
                $content = str_replace($patch['anchor'], $patch['anchor'] . "\n" . $block, $content);
            } else {
                $content .= "\n" . $block . "\n";
            }
            file_put_contents($fullPath, $content);
            $patched[] = $resolvedRel;
        }
        return $patched;
    }

    public function install(): array {
        $patches = [
  [
    'targetFile' => 'application/views/tema/rodape.php',
    'fallbackFiles' => ['application/views/tema/topo.php', 'application/views/tema/menu.php'],
    'optional' => false,
    'anchor' => '</body>',
    'snippetB64' => 'PD9waHAKJF9fcG1DbGtDZmcgPSBbJ3Nob3dTZWNvbmRzJyA9PiB0cnVlLCAnc2hvd0RhdGUnID0+IHRydWUsICdzaG93V2VhdGhlcicgPT4gdHJ1ZV07CiRfX3BtQ2xrRmlsZSA9IGRlZmluZWQoJ0FQUFBBVEgnKSA/IEFQUFBBVEggLiAnY2FjaGUvcG1fcmVsb2dpb19jbGltYS5qc29uJyA6ICcnOwppZiAoJF9fcG1DbGtGaWxlICE9PSAnJyAmJiBpc19maWxlKCRfX3BtQ2xrRmlsZSkpIHsKICAgICRfX3BtQ2xrUGFyc2VkID0ganNvbl9kZWNvZGUoKHN0cmluZylAZmlsZV9nZXRfY29udGVudHMoJF9fcG1DbGtGaWxlKSwgdHJ1ZSk7CiAgICBpZiAoaXNfYXJyYXkoJF9fcG1DbGtQYXJzZWQpKSB7ICRfX3BtQ2xrQ2ZnID0gYXJyYXlfbWVyZ2UoJF9fcG1DbGtDZmcsICRfX3BtQ2xrUGFyc2VkKTsgfQp9CiRfX3BtQXNzZXRCYXNlID0gZnVuY3Rpb25fZXhpc3RzKCdiYXNlX3VybCcpID8gcnRyaW0oKHN0cmluZyliYXNlX3VybCgpLCAnLycpIDogJyc7Cj8+CjxsaW5rIHJlbD0ic3R5bGVzaGVldCIgaHJlZj0iPD9waHAgZWNobyBodG1sc3BlY2lhbGNoYXJzKCRfX3BtQXNzZXRCYXNlIC4gJy9hc3NldHMvY3NzL3BtX3JlbG9naW8uY3NzP3Y9Mi4wLjEnLCBFTlRfUVVPVEVTLCAnVVRGLTgnKTsgPz4iIC8+CjxkaXYgaWQ9InBtLXJlbG9naW8tY2xpbWEtY29uZmlnIiBkYXRhLWNvbmZpZz0iPD9waHAgZWNobyBodG1sc3BlY2lhbGNoYXJzKChzdHJpbmcpanNvbl9lbmNvZGUoJF9fcG1DbGtDZmcpLCBFTlRfUVVPVEVTLCAnVVRGLTgnKTsgPz4iPjwvZGl2Pgo8c2NyaXB0IHNyYz0iPD9waHAgZWNobyBodG1sc3BlY2lhbGNoYXJzKCRfX3BtQXNzZXRCYXNlIC4gJy9hc3NldHMvanMvcG1fcmVsb2dpby5qcz92PTIuMC4xJywgRU5UX1FVT1RFUywgJ1VURi04Jyk7ID8+IiBkZWZlcj48L3NjcmlwdD4=',
  ],
  [
    'targetFile' => 'application/config/permissions_map.php',
    'fallbackFiles' => [],
    'optional' => true,
    'patchType' => 'php_config',
    'anchor' => '$config[\'permissions_map\'] = [',
    'snippetB64' => 'ICAgICdSZWxvZ2lvX2NsaW1hJyA9PiBbJ2luZGV4JyA9PiAnKiddLA==',
  ]
        ];
        $targets = [];
        foreach ($patches as $p) {
            $resolved = $this->resolveTargetFile((string)$p['targetFile'], $p['fallbackFiles'] ?? []);
            if ($resolved !== null) $targets[] = $resolved;
        }
        $backupPath = $this->backupOriginalFiles($targets);
        $migrated = $this->runMigrations();
        $patchedFiles = $this->applyCodePatches($patches);
        return [
            'ok' => $migrated,
            'module' => 'mapos-topbar-relogio',
            'version' => '1.0.1',
            'backupDir' => $backupPath,
            'patchedFiles' => $patchedFiles,
        ];
    }
}
