<?php
// Funções utilitárias usadas pelas páginas (escape de HTML, CSRF,
// mensagens flash, formatação) e as constantes do domínio.

declare(strict_types=1);

const SEVERIDADES = ['Baixa', 'Média', 'Alta', 'Crítica'];
const STATUSES    = ['Pendente', 'Reprovado', 'Corrigido'];
const STATUS_PASSO = ['Não executado', 'Sucesso', 'Falha', 'Bloqueado'];

// RNF05 — limites de tamanho por tipo de mídia de evidência.
const LIMITE_IMAGEM_BYTES = 10 * 1024 * 1024;  // 10 MB
const LIMITE_VIDEO_BYTES  = 100 * 1024 * 1024; // 100 MB

// Usuário de demonstração criado pelo instalador (database/seed.php).
// Só é usado na instalação local; não aparece mais na tela de login.
const DEMO_EMAIL = 'qa@rets.app';
const DEMO_SENHA = 'demo1234';

// Cadastro público pela tela de login. Desligado para a validação com os
// analistas de QA: sem perfis, todo usuário vê todos os relatórios, então as
// contas passam a ser criadas pelo administrador (database/criar_usuario.php).
const CADASTRO_ABERTO = false;

// Tipos de arquivo aceitos como evidência (RF02/RF03).
const TIPOS_EVIDENCIA = [
    'image/png'  => ['tipo' => 'imagem', 'ext' => 'png'],
    'image/jpeg' => ['tipo' => 'imagem', 'ext' => 'jpg'],
    'video/mp4'  => ['tipo' => 'video',  'ext' => 'mp4'],
];

function config(string $chave): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
        // Na hospedagem, config.local.php (fora do Git) sobrescreve os valores locais.
        $local = __DIR__ . '/config.local.php';
        if (is_file($local)) {
            $config = array_replace_recursive($config, require $local);
        }
    }
    return $config[$chave];
}

/** Escapa texto para exibir em HTML (evita XSS). */
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function redirecionar(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Endereço do sistema (ex.: https://rets-tcc.alwaysdata.net), usado nos links do PDF. */
function url_base(): string
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $pasta = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $pasta;
}

// ---------- CSRF: todo formulário POST leva um token da sessão ----------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verificar(): void
{
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || !hash_equals(csrf_token(), $enviado)) {
        http_response_code(400);
        exit('Requisição inválida (token CSRF ausente ou expirado). Volte e tente novamente.');
    }
}

// ---------- Mensagens flash (aparecem uma vez após um redirecionamento) ----------

function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

function flashes(): array
{
    $lista = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $lista;
}

// ---------- Leitura de parâmetros ----------

function param_texto(array $origem, string $chave): string
{
    $valor = $origem[$chave] ?? '';
    // mb_scrub descarta bytes que não são UTF-8 válido (o banco recusaria).
    return is_string($valor) ? trim(mb_scrub($valor, 'UTF-8')) : '';
}

function param_int(array $origem, string $chave): ?int
{
    $valor = $origem[$chave] ?? null;
    return is_string($valor) && ctype_digit($valor) ? (int) $valor : null;
}

// ---------- Formatação ----------

function data_br(string $dataHora, bool $comHora = false): string
{
    $dt = new DateTime($dataHora);
    return $dt->format($comHora ? 'd/m/Y H:i' : 'd/m/Y');
}

function formatar_bytes(int $bytes): string
{
    return number_format($bytes / (1024 * 1024), 1, ',', '.') . ' MB';
}

/** Gera um nome de arquivo seguro (sem acentos/espaços) a partir de um texto. */
function slug(string $texto, int $limite = 60): string
{
    $mapa = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];
    $texto = strtr(mb_strtolower($texto, 'UTF-8'), $mapa);
    $texto = trim((string) preg_replace('/[^a-z0-9]+/', '-', $texto), '-');
    return substr($texto, 0, $limite) ?: 'relatorio';
}

// ---------- Chips de severidade/status ----------

function badge_severidade(string $valor): string
{
    $classes = ['Baixa' => 'verde', 'Média' => 'amarelo', 'Alta' => 'laranja', 'Crítica' => 'vermelho'];
    return '<span class="badge badge-' . ($classes[$valor] ?? 'cinza') . '">' . e($valor) . '</span>';
}

function badge_status(string $valor): string
{
    $classes = ['Pendente' => 'cinza', 'Reprovado' => 'vermelho', 'Corrigido' => 'verde'];
    return '<span class="badge badge-' . ($classes[$valor] ?? 'cinza') . '">' . e($valor) . '</span>';
}
