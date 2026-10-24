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

$inicio = hrtime(true);
$pdf = gerar_pdf_relatorio($relatorio, listar_passos($id), listar_evidencias($id), url_base());
$conteudo = $pdf->Output('S');
$ms = (hrtime(true) - $inicio) / 1e6;

// RNF06 — tempo de geração e pico de memória, visíveis nas ferramentas do
// navegador (aba Rede) e usados na medição do TCC.
header(sprintf('Server-Timing: pdf;dur=%.0f;desc="Geracao do PDF"', $ms));
header('X-RETS-Memoria-Pico: ' . round(memory_get_peak_usage(true) / 1048576, 1) . ' MB');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="relatorio-' . slug($relatorio['titulo']) . '.pdf"');
header('Content-Length: ' . strlen($conteudo));
header('Cache-Control: private, max-age=0, must-revalidate');
echo $conteudo;
