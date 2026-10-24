<?php
// RF01 — cadastro (e edição) de relatórios de bugs técnicos.

require __DIR__ . '/../app/bootstrap.php';
$usuario = exigir_login();

$id = param_int($_GET, 'id');
$relatorio = $id ? buscar_relatorio($id) : null;
if ($id && !$relatorio) {
    http_response_code(404);
    exit('Relatório não encontrado.');
}

$dados = [
    'titulo'      => $relatorio['titulo'] ?? '',
    'descricao'   => $relatorio['descricao'] ?? '',
    'pre_condicoes' => $relatorio['pre_condicoes'] ?? '',
    'severidade'  => $relatorio['severidade'] ?? 'Média',
    'status'      => $relatorio['status'] ?? 'Pendente',
    'projeto_id'  => (int) ($relatorio['projeto_id'] ?? 0),
    'ambiente_id' => (int) ($relatorio['ambiente_id'] ?? 0),
];

// Só projetos ativos podem receber relatórios; ao editar, o projeto
// atual continua disponível mesmo que tenha sido desativado.
$projetos = array_values(array_filter(
    listar_projetos(),
    fn ($p) => $p['ativo'] || (int) $p['id'] === $dados['projeto_id']
));
$ambientes = listar_ambientes();
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $dados = [
        'titulo'      => param_texto($_POST, 'titulo'),
        'descricao'   => param_texto($_POST, 'descricao'),
        'pre_condicoes' => param_texto($_POST, 'pre_condicoes'),
        'severidade'  => $_POST['severidade'] ?? '',
        'status'      => $_POST['status'] ?? '',
        'projeto_id'  => param_int($_POST, 'projeto_id') ?? 0,
        'ambiente_id' => param_int($_POST, 'ambiente_id') ?? 0,
    ];

    if ($dados['titulo'] === '') {
        $erros[] = 'Informe o título.';
    }
    if (!in_array($dados['severidade'], SEVERIDADES, true)) {
        $erros[] = 'Severidade inválida.';
    }
    if (!in_array($dados['status'], STATUSES, true)) {
        $erros[] = 'Status inválido.';
    }
    if (!in_array($dados['projeto_id'], array_map('intval', array_column($projetos, 'id')), true)) {
        $erros[] = 'Selecione um projeto ativo.';
    }
    if (!in_array($dados['ambiente_id'], array_map('intval', array_column($ambientes, 'id')), true)) {
        $erros[] = 'Selecione um ambiente.';
    }

    if (!$erros) {
        $novoId = salvar_relatorio($id, $dados, (int) $usuario['id']);
        flash('sucesso', $id ? 'Relatório atualizado.' : 'Relatório cadastrado.');
        redirecionar("relatorio.php?id=$novoId");
    }
}

layout_inicio($id ? 'Editar Relatório' : 'Novo Relatório', 'relatorios');

if (!$projetos || !$ambientes): ?>
    <div class="vazio">
        Cadastre pelo menos um <strong>projeto ativo</strong> e um <strong>ambiente</strong> antes de criar um relatório.
    </div>
<?php else: ?>
<div class="coluna-estreita">
    <h1 class="titulo-pagina"><?= $id ? 'Editar Relatório' : 'Novo Relatório' ?></h1>

    <?php foreach ($erros as $erro): ?>
        <div class="flash flash-erro"><?= e($erro) ?></div>
    <?php endforeach; ?>

    <form method="post" class="card form-coluna form-relatorio">
        <?= csrf_campo() ?>
        <label class="campo">
            <span>Título</span>
            <input name="titulo" required maxlength="200" value="<?= e($dados['titulo']) ?>" class="input">
        </label>

        <label class="campo">
            <span>Descrição do erro</span>
            <textarea name="descricao" rows="3" class="input"><?= e($dados['descricao']) ?></textarea>
        </label>

        <label class="campo">
            <span>Pré-condições</span>
            <textarea name="pre_condicoes" rows="2" class="input" placeholder="Ex.: usuário logado como analista; projeto com ao menos um relatório cadastrado"><?= e($dados['pre_condicoes']) ?></textarea>
        </label>

        <div class="duas-colunas">
            <label class="campo">
                <span>Severidade</span>
                <select name="severidade" class="input">
                    <?php foreach (SEVERIDADES as $s): ?>
                        <option <?= $dados['severidade'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="campo">
                <span>Status</span>
                <select name="status" class="input">
                    <?php foreach (STATUSES as $s): ?>
                        <option <?= $dados['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="duas-colunas">
            <label class="campo">
                <span>Projeto</span>
                <select name="projeto_id" class="input">
                    <?php foreach ($projetos as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= $dados['projeto_id'] === (int) $p['id'] ? 'selected' : '' ?>>
                            <?= e($p['nome']) ?><?= $p['ativo'] ? '' : ' (desativado)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="campo">
                <span>Ambiente</span>
                <select name="ambiente_id" class="input">
                    <?php foreach ($ambientes as $a): ?>
                        <option value="<?= $a['id'] ?>" <?= $dados['ambiente_id'] === (int) $a['id'] ? 'selected' : '' ?>>
                            <?= e($a['sistema_operacional']) ?> · <?= e($a['navegador']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="botoes">
            <button type="submit" class="btn btn-primario">Salvar</button>
            <a href="<?= $id ? "relatorio.php?id=$id" : 'index.php' ?>" class="btn btn-contorno">Cancelar</a>
        </div>
    </form>
</div>
<?php endif;
layout_fim();
