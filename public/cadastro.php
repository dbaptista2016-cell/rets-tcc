<?php
// RF07 — cadastro de novo usuário. Após o cadastro o usuário já entra logado.

require __DIR__ . '/../app/bootstrap.php';

if (usuario_atual()) {
    redirecionar('index.php');
}

// Com o cadastro público desligado, a tela não atende nem GET nem POST.
if (!CADASTRO_ABERTO) {
    redirecionar('login.php');
}

const SENHA_MINIMA = 8;

$nome = '';
$email = '';
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $nome = param_texto($_POST, 'nome');
    $email = mb_strtolower(param_texto($_POST, 'email'), 'UTF-8');
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    $confirmacao = is_string($_POST['confirmacao'] ?? null) ? $_POST['confirmacao'] : '';

    if ($nome === '') {
        $erros[] = 'Informe seu nome.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    } elseif (buscar_usuario_por_email($email)) {
        $erros[] = 'Já existe uma conta com este e-mail.';
    }
    if (mb_strlen($senha) < SENHA_MINIMA) {
        $erros[] = 'A senha precisa ter pelo menos ' . SENHA_MINIMA . ' caracteres.';
    } elseif ($senha !== $confirmacao) {
        $erros[] = 'A confirmação não é igual à senha.';
    }

    if (!$erros) {
        entrar_como(criar_usuario(mb_substr($nome, 0, 120), $email, $senha));
        flash('sucesso', 'Conta criada. Bem-vindo(a) ao RETS!');
        redirecionar('index.php');
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Criar conta — RETS</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="pagina-login">
<div class="login-card">
    <p class="login-marca">RETS</p>
    <p class="login-sub">Crie sua conta para registrar relatórios de evidências.</p>

    <form method="post" class="form-coluna">
        <?= csrf_campo() ?>
        <label class="campo">
            <span>Nome</span>
            <input name="nome" required maxlength="120" value="<?= e($nome) ?>" class="input">
        </label>
        <label class="campo">
            <span>E-mail</span>
            <input type="email" name="email" required maxlength="180" value="<?= e($email) ?>" class="input">
        </label>
        <label class="campo">
            <span>Senha (mínimo <?= SENHA_MINIMA ?> caracteres)</span>
            <input type="password" name="senha" required minlength="<?= SENHA_MINIMA ?>" class="input">
        </label>
        <label class="campo">
            <span>Confirmar senha</span>
            <input type="password" name="confirmacao" required minlength="<?= SENHA_MINIMA ?>" class="input">
        </label>

        <?php foreach ($erros as $erro): ?>
            <p class="texto-erro"><?= e($erro) ?></p>
        <?php endforeach; ?>

        <button type="submit" class="btn btn-primario">Criar conta</button>
    </form>

    <p class="login-rodape">Já tem conta? <a href="login.php">Entrar</a></p>
</div>
</body>
</html>
