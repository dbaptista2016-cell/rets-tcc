<?php
// RF07 — tela de login.

require __DIR__ . '/../app/bootstrap.php';

if (usuario_atual()) {
    redirecionar('index.php');
}

$email = DEMO_EMAIL;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $email = param_texto($_POST, 'email');
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';

    if (fazer_login($email, $senha)) {
        redirecionar(destino_pos_login());
    }
    $erro = 'E-mail ou senha inválidos.';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar — RETS</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="pagina-login">
<div class="login-card">
    <p class="login-marca">RETS</p>
    <p class="login-sub">Sistema Automatizado para Geração de Relatórios de Evidências em Testes de Software</p>

    <form method="post" class="form-coluna">
        <?= csrf_campo() ?>
        <label class="campo">
            <span>E-mail</span>
            <input type="email" name="email" required value="<?= e($email) ?>" class="input">
        </label>
        <label class="campo">
            <span>Senha</span>
            <input type="password" name="senha" required value="<?= $erro ? '' : e(DEMO_SENHA) ?>" class="input">
        </label>

        <?php if ($erro): ?>
            <p class="texto-erro"><?= e($erro) ?></p>
        <?php endif; ?>

        <button type="submit" class="btn btn-primario">Entrar</button>
    </form>

    <p class="login-rodape">Não tem conta? <a href="cadastro.php">Criar conta</a></p>

    <div class="login-demo">
        <p><strong>Login de demonstração (já preenchido):</strong></p>
        <p><?= e(DEMO_EMAIL) ?> / <?= e(DEMO_SENHA) ?></p>
    </div>
</div>
</body>
</html>
