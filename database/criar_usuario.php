<?php
// Cria uma conta de usuário pelo terminal. Com o cadastro público desligado
// (CADASTRO_ABERTO = false), é assim que os participantes recebem acesso.
//
//     php database/criar_usuario.php "Nome Completo" email@exemplo.com
//
// A senha é gerada aleatoriamente e mostrada uma única vez; só o hash
// bcrypt fica no banco. O usuário pode ser informado da senha pessoalmente.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execute pelo terminal.');
}

require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/repo.php';

[$nome, $email] = [trim($argv[1] ?? ''), mb_strtolower(trim($argv[2] ?? ''), 'UTF-8')];
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php database/criar_usuario.php \"Nome\" email@exemplo.com\n");
    exit(1);
}
if (buscar_usuario_por_email($email)) {
    fwrite(STDERR, "Já existe uma conta com o e-mail {$email}.\n");
    exit(1);
}

// 10 caracteres sem os que confundem na leitura (0/O, 1/l/I).
$alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
$senha = '';
for ($i = 0; $i < 10; $i++) {
    $senha .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
}

$id = criar_usuario($nome, $email, $senha);
echo "Usuário #{$id} criado: {$nome} <{$email}>\nSenha: {$senha}\n";
