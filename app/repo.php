<?php
// Funções de acesso ao banco (CRUD) para cada entidade do domínio:
// Usuario, Projeto, Ambiente, Relatorio, Passo e Evidencia.

declare(strict_types=1);

function agora(): string
{
    return date('Y-m-d H:i:s');
}

// ---------- Usuarios (RF07) ----------

function buscar_usuario_por_email(string $email): ?array
{
    $st = db()->prepare('SELECT * FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    return $st->fetch() ?: null;
}

function buscar_usuario(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM usuarios WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Cadastra um usuário guardando só o hash bcrypt da senha (RNF08). */
function criar_usuario(string $nome, string $email, string $senha): int
{
    db()->prepare('INSERT INTO usuarios (nome, email, senha_hash) VALUES (?, ?, ?)')
        ->execute([$nome, $email, password_hash($senha, PASSWORD_BCRYPT)]);
    return (int) db()->lastInsertId();
}

// ---------- Projetos (RF08) ----------

function listar_projetos(bool $somenteAtivos = false): array
{
    $sql = 'SELECT * FROM projetos' . ($somenteAtivos ? ' WHERE ativo = 1' : '') . ' ORDER BY nome';
    return db()->query($sql)->fetchAll();
}

function buscar_projeto(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM projetos WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function salvar_projeto(?int $id, string $nome, string $descricao): int
{
    if ($id) {
        db()->prepare('UPDATE projetos SET nome = ?, descricao = ? WHERE id = ?')
            ->execute([$nome, $descricao, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO projetos (nome, descricao, ativo, criado_em) VALUES (?, ?, 1, ?)')
        ->execute([$nome, $descricao, agora()]);
    return (int) db()->lastInsertId();
}

/** Desativar é soft delete: o registro continua no banco com ativo = 0. */
function definir_projeto_ativo(int $id, bool $ativo): void
{
    db()->prepare('UPDATE projetos SET ativo = ? WHERE id = ?')->execute([$ativo ? 1 : 0, $id]);
}

// ---------- Ambientes (RF11) ----------

function listar_ambientes(): array
{
    return db()->query('SELECT * FROM ambientes ORDER BY sistema_operacional, navegador')->fetchAll();
}

function buscar_ambiente(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM ambientes WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function salvar_ambiente(?int $id, string $sistemaOperacional, string $navegador): int
{
    if ($id) {
        db()->prepare('UPDATE ambientes SET sistema_operacional = ?, navegador = ? WHERE id = ?')
            ->execute([$sistemaOperacional, $navegador, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO ambientes (sistema_operacional, navegador) VALUES (?, ?)')
        ->execute([$sistemaOperacional, $navegador]);
    return (int) db()->lastInsertId();
}

function contar_relatorios_do_ambiente(int $id): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM relatorios WHERE ambiente_id = ?');
    $st->execute([$id]);
    return (int) $st->fetchColumn();
}

function excluir_ambiente(int $id): void
{
    db()->prepare('DELETE FROM ambientes WHERE id = ?')->execute([$id]);
}

// ---------- Relatorios (RF01, RF06, RF13) ----------

/**
 * Lista os relatórios em ordem cronológica (mais recente primeiro),
 * aplicando os filtros de pesquisa do RF06.
 */
function listar_relatorios(array $filtros = []): array
{
    $sql = 'SELECT r.*, p.nome AS projeto_nome
              FROM relatorios r
              JOIN projetos p ON p.id = r.projeto_id
             WHERE 1 = 1';
    $args = [];

    if (($filtros['texto'] ?? '') !== '') {
        $sql .= ' AND r.titulo LIKE ?';
        $args[] = '%' . $filtros['texto'] . '%';
    }
    if (!empty($filtros['projeto_id'])) {
        $sql .= ' AND r.projeto_id = ?';
        $args[] = $filtros['projeto_id'];
    }
    if (($filtros['severidade'] ?? '') !== '') {
        $sql .= ' AND r.severidade = ?';
        $args[] = $filtros['severidade'];
    }
    if (($filtros['status'] ?? '') !== '') {
        $sql .= ' AND r.status = ?';
        $args[] = $filtros['status'];
    }

    $sql .= ' ORDER BY r.criado_em DESC, r.id DESC';
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function contar_relatorios(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM relatorios')->fetchColumn();
}

/** Busca o relatório já com os dados do projeto e do ambiente associados. */
function buscar_relatorio(int $id): ?array
{
    $st = db()->prepare(
        'SELECT r.*, p.nome AS projeto_nome, a.sistema_operacional, a.navegador
           FROM relatorios r
           JOIN projetos p  ON p.id = r.projeto_id
           JOIN ambientes a ON a.id = r.ambiente_id
          WHERE r.id = ?'
    );
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function salvar_relatorio(?int $id, array $d): int
{
    $campos = [$d['titulo'], $d['descricao'], $d['severidade'], $d['status'], $d['projeto_id'], $d['ambiente_id']];
    if ($id) {
        db()->prepare(
            'UPDATE relatorios
                SET titulo = ?, descricao = ?, severidade = ?, status = ?, projeto_id = ?, ambiente_id = ?
              WHERE id = ?'
        )->execute([...$campos, $id]);
        return $id;
    }
    db()->prepare(
        'INSERT INTO relatorios (titulo, descricao, severidade, status, projeto_id, ambiente_id, criado_em)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([...$campos, agora()]);
    return (int) db()->lastInsertId();
}

/**
 * Exclui o relatório. Passos e evidências saem junto pelo ON DELETE
 * CASCADE; os arquivos das evidências são apagados do disco aqui.
 */
function excluir_relatorio(int $id): void
{
    $arquivos = array_map('caminho_evidencia', listar_evidencias($id));
    db()->prepare('DELETE FROM relatorios WHERE id = ?')->execute([$id]);
    foreach ($arquivos as $caminho) {
        if (is_file($caminho)) {
            unlink($caminho);
        }
    }
}

// ---------- Passos (RF09, RF10) ----------

function listar_passos(int $relatorioId): array
{
    $st = db()->prepare('SELECT * FROM passos WHERE relatorio_id = ? ORDER BY numero');
    $st->execute([$relatorioId]);
    return $st->fetchAll();
}

function adicionar_passo(int $relatorioId, string $acao, string $esperado, string $obtido): void
{
    $st = db()->prepare('SELECT COALESCE(MAX(numero), 0) + 1 FROM passos WHERE relatorio_id = ?');
    $st->execute([$relatorioId]);
    $numero = (int) $st->fetchColumn();

    db()->prepare(
        'INSERT INTO passos (relatorio_id, numero, acao, resultado_esperado, resultado_obtido) VALUES (?, ?, ?, ?, ?)'
    )->execute([$relatorioId, $numero, $acao, $esperado, $obtido]);
}

/** Remove um passo e renumera os seguintes, mantendo a sequência 1, 2, 3… */
function excluir_passo(int $relatorioId, int $passoId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM passos WHERE id = ? AND relatorio_id = ?')->execute([$passoId, $relatorioId]);

    $st = $pdo->prepare('SELECT id FROM passos WHERE relatorio_id = ? ORDER BY numero');
    $st->execute([$relatorioId]);
    $atualizar = $pdo->prepare('UPDATE passos SET numero = ? WHERE id = ?');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $i => $id) {
        $atualizar->execute([$i + 1, $id]);
    }
    $pdo->commit();
}

// ---------- Evidencias (RF02, RF03, RF12) ----------

function listar_evidencias(int $relatorioId): array
{
    $st = db()->prepare('SELECT * FROM evidencias WHERE relatorio_id = ? ORDER BY criado_em, id');
    $st->execute([$relatorioId]);
    return $st->fetchAll();
}

function buscar_evidencia(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM evidencias WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function caminho_evidencia(array $evidencia): string
{
    return config('pasta_evidencias') . '/' . $evidencia['arquivo'];
}

function salvar_evidencia(int $relatorioId, string $tipo, string $legenda, string $nomeOriginal, string $mime, string $arquivo, int $tamanho): void
{
    db()->prepare(
        'INSERT INTO evidencias (relatorio_id, tipo, legenda, nome_arquivo, mime_type, arquivo, tamanho_bytes, criado_em)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$relatorioId, $tipo, $legenda, $nomeOriginal, $mime, $arquivo, $tamanho, agora()]);
}

/** Apaga o registro e também o arquivo gravado em disco. */
function excluir_evidencia(int $relatorioId, int $id): void
{
    $ev = buscar_evidencia($id);
    if (!$ev || (int) $ev['relatorio_id'] !== $relatorioId) {
        return;
    }
    db()->prepare('DELETE FROM evidencias WHERE id = ?')->execute([$id]);
    $caminho = caminho_evidencia($ev);
    if (is_file($caminho)) {
        unlink($caminho);
    }
}
