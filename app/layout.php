<?php
// Estrutura comum das telas logadas: menu lateral + área de conteúdo.

declare(strict_types=1);

function layout_inicio(string $titulo, string $menuAtivo): void
{
    $usuario = usuario_atual();
    $itens = [
        'relatorios' => ['index.php', 'Relatórios'],
        'projetos'   => ['projetos.php', 'Projetos'],
        'ambientes'  => ['ambientes.php', 'Ambientes'],
    ];
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> — RETS</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div>
            <div class="marca">
                <p class="marca-nome">RETS</p>
                <p class="marca-sub">Relatórios de Evidências</p>
            </div>
            <nav class="menu">
                <?php foreach ($itens as $chave => [$href, $rotulo]): ?>
                    <a href="<?= $href ?>" class="<?= $chave === $menuAtivo ? 'ativo' : '' ?>"><?= $rotulo ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="usuario">
            <p class="usuario-nome"><?= e($usuario['nome'] ?? '') ?></p>
            <p class="usuario-email"><?= e($usuario['email'] ?? '') ?></p>
            <form method="post" action="logout.php">
                <?= csrf_campo() ?>
                <button type="submit" class="btn-sair">Sair</button>
            </form>
        </div>
    </aside>
    <main class="conteudo">
        <div class="container">
            <?php foreach (flashes() as $f): ?>
                <div class="flash flash-<?= e($f['tipo']) ?>"><?= e($f['mensagem']) ?></div>
            <?php endforeach; ?>
    <?php
}

function layout_fim(): void
{
    ?>
        </div>
    </main>
</div>
</body>
</html>
    <?php
}
