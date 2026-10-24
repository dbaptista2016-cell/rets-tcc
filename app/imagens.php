<?php
// RNF06 — versão reduzida das imagens de evidência, usada no PDF.
//
// Medição na hospedagem (out/2026): reduzir a imagem a cada exportação
// levava 15 s para 20 capturas de tela 3840x2160, quase todo o tempo gasto
// decodificando e redimensionando o original com a GD. Por isso a versão
// reduzida (JPEG de até 900px de largura) é gerada uma única vez, no upload,
// e guardada ao lado do original; o PDF só reaproveita esse arquivo.

declare(strict_types=1);

const PDF_MAX_LARGURA_IMG = 900;

/** Caminho da versão para PDF: storage/evidencias/<arquivo>.pdf.jpg */
function caminho_versao_pdf(string $arquivo): string
{
    return config('pasta_evidencias') . '/' . $arquivo . '.pdf.jpg';
}

/** Gera (ou regera) a versão para PDF a partir do arquivo original. Devolve false se não for imagem válida. */
function gerar_versao_pdf(string $arquivo): bool
{
    $caminho = config('pasta_evidencias') . '/' . $arquivo;
    $info = @getimagesize($caminho);
    if (!$info) {
        return false;
    }
    $origem = match ($info[2]) {
        IMAGETYPE_PNG  => @imagecreatefrompng($caminho),
        IMAGETYPE_JPEG => @imagecreatefromjpeg($caminho),
        default        => false,
    };
    if (!$origem) {
        return false;
    }

    [$w, $h] = $info;
    $escala = min(1, PDF_MAX_LARGURA_IMG / $w);
    $nw = (int) round($w * $escala);
    $nh = (int) round($h * $escala);

    $destino = imagecreatetruecolor($nw, $nh);
    imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255)); // fundo p/ PNG transparente
    imagecopyresampled($destino, $origem, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($origem);

    $ok = imagejpeg($destino, caminho_versao_pdf($arquivo), 82);
    imagedestroy($destino);
    return $ok;
}

/**
 * Devolve a versão para PDF da evidência ['arquivo', 'w', 'h'], gerando-a
 * na hora se ainda não existir (evidências enviadas antes desta mudança).
 */
function versao_pdf_da_imagem(array $evidencia): ?array
{
    $versao = caminho_versao_pdf($evidencia['arquivo']);
    if (!is_file($versao) && !gerar_versao_pdf($evidencia['arquivo'])) {
        return null;
    }
    $info = @getimagesize($versao);
    return $info ? ['arquivo' => $versao, 'w' => $info[0], 'h' => $info[1]] : null;
}
