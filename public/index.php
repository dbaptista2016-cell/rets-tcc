<?php
// Painel de relatórios: lista cronológica (RF13) + filtros de pesquisa (RF06).

require __DIR__ . '/../app/bootstrap.php';
exigir_login();

$filtros = [
    'texto'      => param_texto($_GET, 'q'),
    'projeto_id' => param_int($_GET, 'projeto'),
    'severidade' => in_array($_GET['severidade'] ?? '', SEVERIDADES, true) ? $_GET['severidade'] : '',
    'status'     => in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '',
];

$relatorios = listar_relatorios($filtros);
$total = contar_relatorios();
$projetos = listar_projetos();
$temFiltro = $filtros['texto'] !== '' || $filtros['projeto_id'] || $filtros['severidade'] !== '' || $filtros['status'] !== '';

layout_inicio('Relatórios', 'relatorios');
?>
<div class="cabecalho">
    <div>
        <h1>Relatórios de Evidências</h1>
        <p class="subtitulo"><?= count($relatorios) ?> de <?= $total ?> relatório(s)</p>
    </div>
    <a href="relatorio_form.php" class="btn btn-primario">+ Novo Relatório</a>
</div>

<form method="get" class="filtros">
    <input name="q" placeholder="Buscar por título…" value="<?= e($filtros['texto']) ?>" class="input filtro-texto">
    <select name="projeto" class="input" onchange="this.form.submit()">
        <option value="">Todos os projetos</option>
        <?php foreach ($projetos as $p): ?>
            <option value="<?= $p['id'] ?>" <?= $filtros['projeto_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nome']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="severidade" class="input" onchange="this.form.submit()">
        <option value="">Toda severidade</option>
        <?php foreach (SEVERIDADES as $s): ?>
            <option <?= $filtros['severidade'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status" class="input" onchange="this.form.submit()">
        <option value="">Todo status</option>
        <?php foreach (STATUSES as $s): ?>
            <option <?= $filtros['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="filtros-acoes">
        <button type="submit" class="btn btn-suave">Filtrar</button>
        <?php if ($temFiltro): ?>
            <a href="index.php" class="link-acao">Limpar filtros</a>
        <?php endif; ?>
    </div>
</form>

<?php if (!$relatorios): ?>
    <div class="vazio">Nenhum relatório encontrado para os filtros atuais.</div>
<?php else: ?>
    <div class="grade-cards">
        <?php foreach ($relatorios as $r): ?>
            <a href="relatorio.php?id=<?= $r['id'] ?>" class="card card-link">
                <div class="badges">
                    <?= badge_severidade($r['severidade']) ?>
                    <?= badge_status($r['status']) ?>
                </div>
                <p class="card-titulo"><?= e($r['titulo']) ?></p>
                <p class="card-meta"><?= e($r['projeto_nome']) ?> · <?= data_br($r['criado_em']) ?></p>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layout_fim(); ?>
