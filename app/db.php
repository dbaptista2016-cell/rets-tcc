<?php
// Conexão com o banco relacional (MySQL/MariaDB) via PDO.
// Todas as consultas do sistema usam prepared statements (ver repo.php),
// o que evita SQL injection.

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $c = config('db');
    $dsn = "mysql:host={$c['host']};port={$c['porta']};dbname={$c['nome']};charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $c['usuario'], $c['senha'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<!doctype html><meta charset="utf-8"><title>RETS — banco indisponível</title>'
            . '<body style="font-family:system-ui;padding:2rem;max-width:40rem">'
            . '<h1>Não foi possível conectar ao banco de dados</h1>'
            . '<p>Verifique se o MariaDB está rodando e se o banco foi instalado '
            . '(rode <code>iniciar.bat</code> ou <code>php database/instalar.php</code>).</p>'
            . '<p style="color:#64748b">Detalhe: ' . e($e->getMessage()) . '</p></body>';
        exit;
    }

    return $pdo;
}
