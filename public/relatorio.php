<?php
// Detalhe do relatório: passos de reprodução com status (RF09/RF10),
// upload de evidências de imagem e vídeo com legenda (RF02/RF03/RF12),
// anexadas ao relatório ou a um passo (AnexoPasso), e exportação em PDF
// (RF04/RF05).

require __DIR__ . '/../app/bootstrap.php';
exigir_login();

$id = param_int($_GET, 'id');
$relatorio = $id ? buscar_relatorio($id) : null;
if (!$relatorio) {
    http_response_code(404);
    exit('Relatório não encontrado.');
}

/**
 * Valida e grava um arquivo de evidência. Devolve a mensagem de erro,
 * ou null se deu certo.
 */
function processar_upload(int $relatorioId, ?int $passoId, array $arquivo, string $legenda): ?string
{
    if ($passoId !== null && !passo_do_relatorio($relatorioId, $passoId)) {
        return 'Passo inválido.';
    }
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return 'Selecione um arquivo.';
    }
    if (in_array($arquivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return 'Arquivo maior que o limite aceito pelo servidor.';
    }
    if ($arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
        return 'Falha no envio do arquivo. Tente novamente.';
    }

    // O tipo é detectado pelo conteúdo do arquivo, não pela extensão.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);
    if (!isset(TIPOS_EVIDENCIA[$mime])) {
        return 'Formato não aceito. Envie imagens PNG/JPG ou vídeos MP4.';
    }
    ['tipo' => $tipo, 'ext' => $ext] = TIPOS_EVIDENCIA[$mime];

    $limite = $tipo === 'video' ? LIMITE_VIDEO_BYTES : LIMITE_IMAGEM_BYTES;
    if ($arquivo['size'] > $limite) {
        return sprintf(
            'Arquivo muito grande (%s). Limite para %s: %s.',
            formatar_bytes($arquivo['size']),
            $tipo === 'video' ? 'vídeo' : 'imagem',
            formatar_bytes($limite)
        );
    }

    $nomeGravado = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($arquivo['tmp_name'], config('pasta_evidencias') . '/' . $nomeGravado)) {
        return 'Não foi possível gravar o arquivo no servidor.';
    }

    // RNF06: a versão reduzida para o PDF é gerada uma vez, aqui, e não a cada exportação.
    if ($tipo === 'imagem') {
        gerar_versao_pdf($nomeGravado);
    }

    $nomeOriginal = mb_substr(basename((string) $arquivo['name']), 0, 255);
    salvar_evidencia($relatorioId, $passoId, $tipo, mb_substr($legenda, 0, 255), $nomeOriginal, $mime, $nomeGravado, (int) $arquivo['size']);
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Se o envio passar do post_max_size do PHP, o $_POST chega vazio.
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('erro', 'Arquivo maior que o limite aceito pelo servidor.');
        redirecionar("relatorio.php?id=$id");
    }
    csrf_verificar();

    switch ($_POST['acao'] ?? '') {
        case 'adicionar_passo':
            $acao = param_texto($_POST, 'acao_passo');
            if ($acao === '') {
                flash('erro', 'Descreva a ação realizada no passo.');
            } else {
                $status = in_array($_POST['status_passo'] ?? '', STATUS_PASSO, true) ? $_POST['status_passo'] : 'Não executado';
                adicionar_passo($id, $acao, param_texto($_POST, 'resultado_esperado'), param_texto($_POST, 'resultado_obtido'), $status);
                flash('sucesso', 'Passo adicionado.');
            }
            break;

        case 'status_passo':
            $passoId = param_int($_POST, 'passo_id');
            if ($passoId && in_array($_POST['status_passo'] ?? '', STATUS_PASSO, true)) {
                definir_status_passo($id, $passoId, $_POST['status_passo']);
                flash('sucesso', 'Status do passo atualizado.');
            }
            break;

        case 'remover_passo':
            if ($passoId = param_int($_POST, 'passo_id')) {
                excluir_passo($id, $passoId);
                flash('sucesso', 'Passo removido.');
            }
            break;

        case 'enviar_evidencia':
            $passoId = param_int($_POST, 'passo_id') ?: null; // vazio = evidência geral do relatório
            $erro = processar_upload($id, $passoId, $_FILES['arquivo'] ?? [], param_texto($_POST, 'legenda'));
            $erro ? flash('erro', $erro) : flash('sucesso', 'Evidência anexada.');
            break;

        case 'excluir_relatorio':
            excluir_relatorio($id);
            flash('sucesso', 'Relatório excluído.');
            redirecionar('index.php');

        case 'remover_evidencia':
            if ($evId = param_int($_POST, 'evidencia_id')) {
                excluir_evidencia($id, $evId);
                flash('sucesso', 'Evidência removida.');
            }
            break;
    }
    redirecionar("relatorio.php?id=$id");
}

$passos = listar_passos($id);
$evidenciasPorPasso = agrupar_evidencias_por_passo(listar_evidencias($id));

/** Card de uma evidência (imagem ou vídeo), com legenda e botão de remover. */
function card_evidencia(array $ev): void
{
    ?>
    <div class="card evidencia">
        <?php if ($ev['tipo'] === 'imagem'): ?>
            <a href="arquivo.php?id=<?= $ev['id'] ?>" target="_blank">
                <img src="arquivo.php?id=<?= $ev['id'] ?>" alt="<?= e($ev['legenda'] ?: $ev['nome_arquivo']) ?>">
            </a>
        <?php else: ?>
            <video src="arquivo.php?id=<?= $ev['id'] ?>" controls preload="metadata"></video>
        <?php endif; ?>
        <div class="evidencia-info">
            <div class="evidencia-textos">
                <p class="evidencia-nome"><?= e($ev['nome_arquivo']) ?></p>
                <?php if ($ev['legenda'] !== ''): ?>
                    <p class="evidencia-legenda"><?= e($ev['legenda']) ?></p>
                <?php endif; ?>
            </div>
            <form method="post">
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="remover_evidencia">
                <input type="hidden" name="evidencia_id" value="<?= $ev['id'] ?>">
                <button type="submit" class="link-acao link-perigo">Remover</button>
            </form>
        </div>
    </div>
    <?php
}

layout_inicio($relatorio['titulo'], 'relatorios');
?>
<a href="index.php" class="voltar">← Voltar</a>

<div class="cabecalho cabecalho-topo">
    <div>
        <div class="badges">
            <?= badge_severidade($relatorio['severidade']) ?>
            <?= badge_status($relatorio['status']) ?>
        </div>
        <h1><?= e($relatorio['titulo']) ?></h1>
        <p class="subtitulo">
            <?= e($relatorio['projeto_nome']) ?> ·
            <?= e($relatorio['sistema_operacional']) ?> · <?= e($relatorio['navegador']) ?> ·
            <?= data_br($relatorio['criado_em'], true) ?> · por <?= e($relatorio['autor_nome']) ?>
        </p>
        <?php if ($relatorio['descricao'] !== ''): ?>
            <p class="descricao"><?= nl2br(e($relatorio['descricao'])) ?></p>
        <?php endif; ?>
        <?php if ($relatorio['pre_condicoes'] !== ''): ?>
            <p class="descricao"><strong>Pré-condições:</strong> <?= nl2br(e($relatorio['pre_condicoes'])) ?></p>
        <?php endif; ?>
    </div>
    <div class="botoes">
        <a href="relatorio_form.php?id=<?= $id ?>" class="btn btn-contorno">Editar</a>
        <a href="exportar_pdf.php?id=<?= $id ?>" class="btn btn-primario">Exportar PDF</a>
        <form method="post" onsubmit="return confirm('Excluir este relatório, com todos os passos e evidências?');">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="excluir_relatorio">
            <button type="submit" class="btn btn-perigo">Excluir</button>
        </form>
    </div>
</div>

<section class="secao">
    <h2>Passos de reprodução</h2>
    <div class="pilha">
        <?php foreach ($passos as $p): ?>
            <div class="card passo">
                <div class="passo-topo">
                    <p class="passo-acao"><?= (int) $p['numero'] ?>. <?= e($p['acao']) ?></p>
                    <div class="passo-controles">
                        <form method="post">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="acao" value="status_passo">
                            <input type="hidden" name="passo_id" value="<?= $p['id'] ?>">
                            <select name="status_passo" class="input input-pequeno status-<?= e(slug($p['status'])) ?>" onchange="this.form.submit()" aria-label="Status do passo <?= (int) $p['numero'] ?>">
                                <?php foreach (STATUS_PASSO as $st): ?>
                                    <option <?= $p['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button type="submit" class="link-acao">Salvar</button></noscript>
                        </form>
                        <form method="post">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="acao" value="remover_passo">
                            <input type="hidden" name="passo_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="link-acao link-perigo">Remover</button>
                        </form>
                    </div>
                </div>
                <div class="duas-colunas">
                    <p class="resultado resultado-esperado"><strong>Esperado:</strong> <?= e($p['resultado_esperado'] ?: '—') ?></p>
                    <p class="resultado resultado-obtido status-<?= e(slug($p['status'])) ?>"><strong>Obtido:</strong> <?= e($p['resultado_obtido'] ?: '—') ?></p>
                </div>
                <?php if (!empty($evidenciasPorPasso[(int) $p['id']])): ?>
                    <div class="grade-cards passo-evidencias">
                        <?php foreach ($evidenciasPorPasso[(int) $p['id']] as $ev) card_evidencia($ev); ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!$passos): ?>
            <p class="vazio vazio-pequeno">Nenhum passo cadastrado ainda.</p>
        <?php endif; ?>
    </div>

    <form method="post" class="card form-passo">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="adicionar_passo">
        <input name="acao_passo" placeholder="Ação realizada" required class="input">
        <input name="resultado_esperado" placeholder="Resultado esperado" class="input">
        <input name="resultado_obtido" placeholder="Resultado obtido" class="input">
        <select name="status_passo" class="input" aria-label="Status do passo">
            <?php foreach (STATUS_PASSO as $st): ?>
                <option><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-suave form-passo-botao">+ Adicionar passo</button>
    </form>
</section>

<section class="secao">
    <h2>Evidências gerais</h2>
    <p class="dica">Evidências do relatório como um todo. As anexadas a um passo aparecem dentro do passo, acima.</p>
    <div class="grade-cards">
        <?php foreach ($evidenciasPorPasso[0] ?? [] as $ev) card_evidencia($ev); ?>
        <?php if (empty($evidenciasPorPasso[0])): ?>
            <p class="vazio vazio-pequeno grade-inteira">Nenhuma evidência geral anexada.</p>
        <?php endif; ?>
    </div>

    <form method="post" enctype="multipart/form-data" class="card form-evidencia">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="enviar_evidencia">
        <div class="form-evidencia-linha">
            <input name="legenda" placeholder="Legenda desta evidência (opcional)" maxlength="255" class="input">
            <select name="passo_id" class="input" aria-label="Anexar a">
                <option value="">Geral (relatório)</option>
                <?php foreach ($passos as $p): ?>
                    <option value="<?= $p['id'] ?>">Passo <?= (int) $p['numero'] ?></option>
                <?php endforeach; ?>
            </select>
            <input type="file" name="arquivo" required accept="image/png,image/jpeg,video/mp4" class="input-arquivo">
            <button type="submit" class="btn btn-primario">Enviar</button>
        </div>
        <p class="dica">Imagens (PNG/JPG) até 10 MB, vídeos (MP4) até 100 MB.</p>
    </form>
</section>
<?php layout_fim(); ?>
