<?php
// RF08 — gerenciar projetos (criar, editar, desativar/reativar).
// Desativar é soft delete: o registro fica no banco com ativo = 0.

require __DIR__ . '/../app/bootstrap.php';
exigir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = $_POST['acao'] ?? '';
    $id = param_int($_POST, 'id');

    if ($acao === 'salvar') {
        $nome = param_texto($_POST, 'nome');
        if ($nome === '') {
            flash('erro', 'Informe o nome do projeto.');
        } else {
            salvar_projeto($id, $nome, param_texto($_POST, 'descricao'));
            flash('sucesso', $id ? 'Projeto atualizado.' : 'Projeto cadastrado.');
        }
    } elseif ($acao === 'alternar' && $id && ($projeto = buscar_projeto($id))) {
        definir_projeto_ativo($id, !$projeto['ativo']);
        flash('sucesso', $projeto['ativo'] ? 'Projeto desativado.' : 'Projeto reativado.');
    }
    redirecionar('projetos.php');
}

$editando = ($idEditar = param_int($_GET, 'editar')) ? buscar_projeto($idEditar) : null;
$projetos = listar_projetos();

layout_inicio('Projetos', 'projetos');
?>
<h1 class="titulo-pagina">Projetos</h1>

<form method="post" class="card form-linha form-projetos">
    <?= csrf_campo() ?>
    <input type="hidden" name="acao" value="salvar">
    <?php if ($editando): ?>
        <input type="hidden" name="id" value="<?= $editando['id'] ?>">
    <?php endif; ?>
    <input name="nome" placeholder="Nome do projeto" required value="<?= e($editando['nome'] ?? '') ?>" class="input">
    <input name="descricao" placeholder="Descrição" value="<?= e($editando['descricao'] ?? '') ?>" class="input">
    <div class="form-linha-botoes">
        <button type="submit" class="btn btn-primario"><?= $editando ? 'Salvar' : 'Adicionar' ?></button>
        <?php if ($editando): ?>
            <a href="projetos.php" class="link-acao">Cancelar</a>
        <?php endif; ?>
    </div>
</form>

<div class="card lista">
    <?php foreach ($projetos as $p): ?>
        <div class="lista-item">
            <div class="<?= $p['ativo'] ? '' : 'inativo' ?>">
                <p class="lista-titulo"><?= e($p['nome']) ?></p>
                <p class="lista-sub"><?= e($p['descricao']) ?></p>
            </div>
            <div class="lista-acoes">
                <span class="badge <?= $p['ativo'] ? 'badge-verde' : 'badge-cinza' ?>"><?= $p['ativo'] ? 'Ativo' : 'Desativado' ?></span>
                <a href="projetos.php?editar=<?= $p['id'] ?>" class="link-acao">Editar</a>
                <form method="post">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="alternar">
                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                    <button type="submit" class="link-acao"><?= $p['ativo'] ? 'Desativar' : 'Reativar' ?></button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$projetos): ?>
        <p class="lista-vazia">Nenhum projeto cadastrado.</p>
    <?php endif; ?>
</div>
<?php layout_fim(); ?>
