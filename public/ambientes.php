<?php
// RF11 — gerenciar ambientes de execução (sistema operacional / navegador).

require __DIR__ . '/../app/bootstrap.php';
exigir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = $_POST['acao'] ?? '';
    $id = param_int($_POST, 'id');

    if ($acao === 'salvar') {
        $so = param_texto($_POST, 'sistema_operacional');
        $navegador = param_texto($_POST, 'navegador');
        if ($so === '' || $navegador === '') {
            flash('erro', 'Informe o sistema operacional e o navegador.');
        } else {
            salvar_ambiente($id, $so, $navegador);
            flash('sucesso', $id ? 'Ambiente atualizado.' : 'Ambiente cadastrado.');
        }
    } elseif ($acao === 'remover' && $id) {
        // A chave estrangeira impede apagar um ambiente usado por relatórios.
        $emUso = contar_relatorios_do_ambiente($id);
        if ($emUso > 0) {
            flash('erro', "Este ambiente está vinculado a $emUso relatório(s) e não pode ser removido.");
        } else {
            excluir_ambiente($id);
            flash('sucesso', 'Ambiente removido.');
        }
    }
    redirecionar('ambientes.php');
}

$editando = ($idEditar = param_int($_GET, 'editar')) ? buscar_ambiente($idEditar) : null;
$ambientes = listar_ambientes();

layout_inicio('Ambientes', 'ambientes');
?>
<h1 class="titulo-pagina">Ambientes de Execução</h1>

<form method="post" class="card form-linha form-ambientes">
    <?= csrf_campo() ?>
    <input type="hidden" name="acao" value="salvar">
    <?php if ($editando): ?>
        <input type="hidden" name="id" value="<?= $editando['id'] ?>">
    <?php endif; ?>
    <input name="sistema_operacional" placeholder="Sistema operacional (ex: Windows 11)" required
           value="<?= e($editando['sistema_operacional'] ?? '') ?>" class="input">
    <input name="navegador" placeholder="Navegador (ex: Chrome 127)" required
           value="<?= e($editando['navegador'] ?? '') ?>" class="input">
    <div class="form-linha-botoes">
        <button type="submit" class="btn btn-primario"><?= $editando ? 'Salvar' : 'Adicionar' ?></button>
        <?php if ($editando): ?>
            <a href="ambientes.php" class="link-acao">Cancelar</a>
        <?php endif; ?>
    </div>
</form>

<div class="card lista">
    <?php foreach ($ambientes as $a): ?>
        <div class="lista-item">
            <p class="lista-texto"><?= e($a['sistema_operacional']) ?> <span class="separador">·</span> <?= e($a['navegador']) ?></p>
            <div class="lista-acoes">
                <a href="ambientes.php?editar=<?= $a['id'] ?>" class="link-acao">Editar</a>
                <form method="post">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="remover">
                    <input type="hidden" name="id" value="<?= $a['id'] ?>">
                    <button type="submit" class="link-acao link-perigo">Remover</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$ambientes): ?>
        <p class="lista-vazia">Nenhum ambiente cadastrado.</p>
    <?php endif; ?>
</div>
<?php layout_fim(); ?>
