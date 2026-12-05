<?php
// Roda NA HOSPEDAGEM (php carga_rnf03.php criar|consulta|apagar).
// criar: projeto temporário "Carga RNF03 (temporário)" com 500 relatórios.
// consulta: mede só a consulta da listagem no servidor (sem rede), 3 vezes por filtro.
// apagar: exclui os relatórios do projeto temporário e o projeto.
$b = getenv('HOME') . '/rets/app/';
require $b . 'helpers.php'; require $b . 'db.php'; require $b . 'repo.php'; require $b . 'imagens.php';
$NOME = 'Carga RNF03 (temporário)';
$acao = $argv[1] ?? '';
$pid = (int) db()->query("SELECT id FROM projetos WHERE nome = " . db()->quote($NOME))->fetchColumn();

if ($acao === 'criar') {
    if (!$pid) {
        db()->prepare('INSERT INTO projetos (nome, descricao, ativo, criado_em) VALUES (?, ?, 1, ?)')
            ->execute([$NOME, 'Carga temporária para medir a listagem (RNF03); apagada após a medição.', agora()]);
        $pid = (int) db()->lastInsertId();
    }
    $amb = (int) db()->query('SELECT MIN(id) FROM ambientes')->fetchColumn();
    $autor = (int) db()->query('SELECT MIN(id) FROM usuarios')->fetchColumn();
    $st = db()->prepare('INSERT INTO relatorios (titulo, descricao, pre_condicoes, severidade, status, projeto_id, ambiente_id, criado_por, criado_em)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $ja = (int) db()->query("SELECT COUNT(*) FROM relatorios WHERE projeto_id = $pid")->fetchColumn();
    db()->beginTransaction();
    for ($i = $ja + 1; $i <= 500; $i++) {
        $st->execute([sprintf('Carga RNF03 %03d: erro ao salvar o formulário %d', $i, $i),
            str_repeat('Descrição de carga para o teste de desempenho da listagem. ', 4),
            'Usuário logado.', SEVERIDADES[$i % 4], STATUSES[$i % 3], $pid, $amb, $autor,
            date('Y-m-d H:i:s', time() - $i * 3600)]);
    }
    db()->commit();
    echo json_encode(['projeto' => $pid, 'total_relatorios' => (int) db()->query('SELECT COUNT(*) FROM relatorios')->fetchColumn()]), "\n";
} elseif ($acao === 'consulta') {
    $out = [];
    foreach (['sem filtro' => [], 'texto "formulário 4"' => ['texto' => 'formulário 4'], 'severidade Alta' => ['severidade' => 'Alta'],
              'projeto + status Pendente' => ['projeto_id' => $pid, 'status' => 'Pendente']] as $nome => $f) {
        $t = [];
        for ($r = 0; $r < 3; $r++) { $i = hrtime(true); $n = count(listar_relatorios($f)); $t[] = round((hrtime(true) - $i) / 1e6, 1); }
        $out[$nome] = ['linhas' => $n, 'ms' => $t];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE), "\n";
} elseif ($acao === 'apagar') {
    $n = 0;
    foreach (db()->query("SELECT id FROM relatorios WHERE projeto_id = $pid")->fetchAll() as $r) { excluir_relatorio((int) $r['id']); $n++; }
    if ($pid) db()->prepare('DELETE FROM projetos WHERE id = ?')->execute([$pid]);
    echo json_encode(['apagados' => $n, 'total_relatorios' => (int) db()->query('SELECT COUNT(*) FROM relatorios')->fetchColumn()]), "\n";
}
