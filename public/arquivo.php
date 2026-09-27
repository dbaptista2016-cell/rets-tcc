<?php
// Entrega o arquivo de uma evidência (imagem ou vídeo) só para usuários
// logados. Suporta requisições parciais (cabeçalho Range), necessárias
// para o player de vídeo do navegador conseguir avançar/voltar.

require __DIR__ . '/../app/bootstrap.php';
exigir_login();
session_write_close(); // libera a sessão enquanto o arquivo é enviado

$id = param_int($_GET, 'id');
$evidencia = $id ? buscar_evidencia($id) : null;
$caminho = $evidencia ? caminho_evidencia($evidencia) : '';
if (!$evidencia || !is_file($caminho)) {
    http_response_code(404);
    exit('Evidência não encontrada.');
}

$tamanho = filesize($caminho);
$inicio = 0;
$fim = $tamanho - 1;

header('Content-Type: ' . $evidencia['mime_type']);
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($evidencia['nome_arquivo']));

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] === '' && $m[2] !== '') {          // bytes=-500 (últimos 500 bytes)
        $inicio = max(0, $tamanho - (int) $m[2]);
    } else {
        $inicio = (int) $m[1];
        if ($m[2] !== '') {
            $fim = min((int) $m[2], $tamanho - 1);
        }
    }
    if ($inicio > $fim || $inicio >= $tamanho) {
        http_response_code(416);
        header("Content-Range: bytes */$tamanho");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $inicio-$fim/$tamanho");
}

$quantidade = $fim - $inicio + 1;
header('Content-Length: ' . $quantidade);

$arquivo = fopen($caminho, 'rb');
fseek($arquivo, $inicio);
while ($quantidade > 0 && !feof($arquivo) && !connection_aborted()) {
    $bloco = fread($arquivo, min(1024 * 256, $quantidade));
    echo $bloco;
    flush();
    $quantidade -= strlen($bloco);
}
fclose($arquivo);
