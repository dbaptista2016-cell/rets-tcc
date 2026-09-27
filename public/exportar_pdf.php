<?php
// RF05 — exporta o relatório como PDF estruturado (download).

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/pdf.php';
exigir_login();

$id = param_int($_GET, 'id');
$relatorio = $id ? buscar_relatorio($id) : null;
if (!$relatorio) {
    http_response_code(404);
    exit('Relatório não encontrado.');
}

$pdf = gerar_pdf_relatorio($relatorio, listar_passos($id), listar_evidencias($id));
$pdf->Output('D', 'relatorio-' . slug($relatorio['titulo']) . '.pdf');
