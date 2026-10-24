<?php
// Carregado no topo de todas as páginas: configura o PHP, abre a sessão
// e disponibiliza as funções do sistema.

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/repo.php';
require_once __DIR__ . '/imagens.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

date_default_timezone_set(config('fuso_horario'));

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('rets_sessao');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}
