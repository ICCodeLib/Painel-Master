<?php
declare(strict_types=1);
/**
 * Snapshot estático+dinâmico do lib.php (Core do Painel Master).
 *
 * Carrega o lib.php (que por sua vez carrega lib/<dominio>.php) num processo
 * isolado e imprime JSON com funções/classes/constantes definidas pelo Core,
 * incluindo assinaturas (parâmetros, tipos, opcionais e padrões escalares).
 * Usado por tests/run.php para provar que uma refatoração estrutural (ex.:
 * quebra do lib.php por domínio, geração 1.0.1) não mudou a superfície
 * pública: o snapshot antes/depois tem de ser idêntico.
 *
 * Só CLI. Não acessa banco, rede nem config.php: o carregamento do lib.php
 * só executa o bootstrap (constantes, checagem de PHP, polyfills).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden');
}

$root = dirname(__DIR__);
require $root . '/lib.php';

function snapshotType(?ReflectionType $type): ?string
{
    if ($type === null) {
        return null;
    }
    if ($type instanceof ReflectionNamedType) {
        return ($type->allowsNull() && $type->getName() !== 'mixed' && $type->getName() !== 'null' ? '?' : '')
            . $type->getName();
    }
    $parts = [];
    foreach ($type->getTypes() as $inner) {
        $parts[] = snapshotType($inner);
    }
    sort($parts);
    return implode($type instanceof ReflectionIntersectionType ? '&' : '|', $parts);
}

function snapshotParams(ReflectionFunctionAbstract $fn): array
{
    $params = [];
    foreach ($fn->getParameters() as $p) {
        $entry = [
            'name' => $p->getName(),
            'type' => snapshotType($p->getType()),
            'byRef' => $p->isPassedByReference(),
            'variadic' => $p->isVariadic(),
            'optional' => $p->isOptional(),
        ];
        if ($p->isDefaultValueAvailable()) {
            $constName = $p->getDefaultValueConstantName();
            if ($constName !== null) {
                $entry['default'] = 'const:' . $constName;
            } else {
                try {
                    $value = $p->getDefaultValue();
                    $entry['default'] = (is_scalar($value) || $value === null || is_array($value))
                        ? $value
                        : get_debug_type($value);
                } catch (Throwable) {
                    $entry['default'] = '<indisponivel>';
                }
            }
        }
        $params[] = $entry;
    }
    return $params;
}

function snapshotInCore(string $file, string $root): bool
{
    // Só lib.php e lib/*.php — exclui as funções deste próprio script.
    $real = realpath($file);
    if ($real === false) {
        return false;
    }
    $rootReal = realpath($root);
    return $real === $rootReal . DIRECTORY_SEPARATOR . 'lib.php'
        || str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR);
}

// Funções definidas pelo Core (lib.php ou lib/*.php), ordenadas por nome.
$functions = [];
foreach (get_defined_functions()['user'] as $name) {
    $ref = new ReflectionFunction($name);
    if (!snapshotInCore((string)$ref->getFileName(), $root)) {
        continue;
    }
    $functions[$name] = [
        'params' => snapshotParams($ref),
        'return' => snapshotType($ref->getReturnType()),
    ];
}
ksort($functions);

// Classes definidas pelo Core, com métodos (nome, visibilidade, estático, assinatura).
$classes = [];
foreach (get_declared_classes() as $name) {
    $ref = new ReflectionClass($name);
    if ($ref->isInternal() || !snapshotInCore((string)$ref->getFileName(), $root)) {
        continue;
    }
    $methods = [];
    foreach ($ref->getMethods() as $method) {
        if ($method->getDeclaringClass()->getName() !== $name) {
            continue;
        }
        $methods[$method->getName()] = [
            'visibility' => $method->isPublic() ? 'public' : ($method->isProtected() ? 'protected' : 'private'),
            'static' => $method->isStatic(),
            'params' => snapshotParams($method),
            'return' => snapshotType($method->getReturnType()),
        ];
    }
    ksort($methods);
    $classes[$name] = [
        'parent' => $ref->getParentClass() ? $ref->getParentClass()->getName() : null,
        'methods' => $methods,
    ];
}
ksort($classes);

// Constantes: só as declaradas com `const` no lib.php/lib/*.php (lista vinda
// do argv[1], JSON gerado pela análise estática em run.php). Isso evita que
// constantes de extensão (ex.: MYSQLI_ASSOC, presente ou não conforme o
// binário PHP) poluam o snapshot.
$declaredConsts = json_decode((string)($argv[1] ?? '[]'), true);
$constants = [];
foreach ((array)$declaredConsts as $name) {
    $constants[$name] = defined($name) ? constant($name) : '<nao-definida>';
}
ksort($constants);

echo json_encode([
    'functions' => $functions,
    'classes' => $classes,
    'constants' => $constants,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
