<?php
// Instalador do banco do RETS. Rode pelo terminal:
//
//     php database/instalar.php            -> cria o que faltar e popula se estiver vazio
//     php database/instalar.php --recriar  -> apaga tudo e recria do zero
//
// Pode ser executado várias vezes: só cria o banco/tabelas que não
// existem e só insere os dados de demonstração se não houver usuários.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execute pelo terminal: php database/instalar.php');
}

require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/repo.php';
require __DIR__ . '/../app/imagens.php';
require __DIR__ . '/seed.php';
require __DIR__ . '/migrar.php';

date_default_timezone_set(config('fuso_horario'));

$recriar = in_array('--recriar', $argv, true);
$c = config('db');
$admin = config('db_admin');
$nome = $c['nome'];

if ($admin !== null) {
    // Ambiente local: usa o administrador do MariaDB para criar o banco e o usuário.
    // Espera o MariaDB subir (útil quando acabou de ser iniciado pelo iniciar.bat).
    $pdoAdmin = null;
    for ($tentativa = 1; $tentativa <= 20; $tentativa++) {
        try {
            $pdoAdmin = new PDO("mysql:host={$c['host']};port={$c['porta']};charset=utf8mb4", $admin['usuario'], $admin['senha'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            break;
        } catch (PDOException $e) {
            if ($tentativa === 20) {
                fwrite(STDERR, "Não foi possível conectar ao MariaDB em {$c['host']}:{$c['porta']}.
{$e->getMessage()}
");
                exit(1);
            }
            usleep(500_000);
        }
    }

    if ($recriar) {
        $pdoAdmin->exec("DROP DATABASE IF EXISTS `$nome`");
    }
    $pdoAdmin->exec("CREATE DATABASE IF NOT EXISTS `$nome` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // Usuário próprio da aplicação, com acesso só ao banco do RETS.
    $usuario = $pdoAdmin->quote($c['usuario']);
    $senha = $pdoAdmin->quote($c['senha']);
    foreach (['localhost', '127.0.0.1'] as $host) {
        $pdoAdmin->exec("CREATE USER IF NOT EXISTS $usuario@'$host' IDENTIFIED BY $senha");
        $pdoAdmin->exec("GRANT ALL PRIVILEGES ON `$nome`.* TO $usuario@'$host'");
    }
    $pdoAdmin->exec('FLUSH PRIVILEGES');
} elseif ($recriar) {
    // Hospedagem: o banco e o usuário foram criados no painel; só as tabelas são recriadas.
    foreach (['evidencias', 'passos', 'relatorios', 'ambientes', 'projetos', 'usuarios'] as $tabela) {
        db()->exec("DROP TABLE IF EXISTS `$tabela`");
    }
}

if ($recriar) {
    foreach (glob(config('pasta_evidencias') . '/*') as $arquivo) {
        if (is_file($arquivo) && basename($arquivo) !== '.gitkeep') {
            unlink($arquivo);
        }
    }
    echo "Banco \"$nome\" apagado.
";
}

// Executa o schema.sql comando por comando.
$sql = (string) preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $comando) {
    db()->exec($comando);
}
migrar_banco();
echo "Banco \"$nome\" e tabelas prontos.\n";

if (!is_dir(config('pasta_evidencias'))) {
    mkdir(config('pasta_evidencias'), 0775, true);
}

$usuarios = (int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
if ($usuarios === 0) {
    popular_demonstracao();
    echo "Dados de demonstração inseridos. Login: " . DEMO_EMAIL . " / " . DEMO_SENHA . "\n";
} else {
    echo "Banco já tem dados; demonstração não reinserida.\n";
}
