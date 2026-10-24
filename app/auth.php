<?php
// RF07 — autenticação por e-mail/senha (login/logout), com sessão PHP.
// RNF08 — a senha nunca é guardada em texto puro: o banco guarda só o
// hash bcrypt (password_hash) e a verificação acontece no servidor
// (password_verify).

declare(strict_types=1);

function usuario_atual(): ?array
{
    static $usuario = false;
    if ($usuario === false) {
        $id = $_SESSION['usuario_id'] ?? null;
        $usuario = is_int($id) ? buscar_usuario($id) : null;
    }
    return $usuario;
}

/**
 * Coloque no topo das páginas que exigem login. Quem não está logado vai
 * para o login e, depois de entrar, volta para o endereço que tentou abrir
 * (ex.: o link de um vídeo no PDF).
 */
function exigir_login(): array
{
    $usuario = usuario_atual();
    if (!$usuario) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $_SESSION['voltar_para'] = $_SERVER['REQUEST_URI'] ?? '';
        }
        redirecionar('login.php');
    }
    return $usuario;
}

/** Endereço para onde ir depois do login: só caminhos do próprio site. */
function destino_pos_login(): string
{
    $destino = $_SESSION['voltar_para'] ?? '';
    unset($_SESSION['voltar_para']);
    $valido = is_string($destino) && preg_match('#^/(?![/\\\\])#', $destino);
    return $valido ? $destino : 'index.php';
}

function fazer_login(string $email, string $senha): bool
{
    $usuario = buscar_usuario_por_email(mb_strtolower(trim($email), 'UTF-8'));
    if (!$usuario || !password_verify($senha, $usuario['senha_hash'])) {
        return false;
    }
    entrar_como((int) $usuario['id']);
    return true;
}

function entrar_como(int $usuarioId): void
{
    // Novo ID de sessão a cada login (evita fixação de sessão).
    session_regenerate_id(true);
    $_SESSION['usuario_id'] = $usuarioId;
}

function fazer_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
