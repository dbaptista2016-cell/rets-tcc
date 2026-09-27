<?php
// RF04/RF05 — compila título, descrição, severidade, status, projeto,
// ambiente, passos (esperado x obtido) e evidências de imagem num PDF
// estruturado, gerado no servidor com a biblioteca FPDF.
// RNF06 — imagens são reduzidas (GD) antes de entrar no PDF para manter a
// geração rápida mesmo com várias evidências.

declare(strict_types=1);

require_once __DIR__ . '/../lib/fpdf/fpdf.php';

const PDF_MARGEM = 48;
const PDF_MAX_LARGURA_IMG = 900;

/**
 * As fontes padrão do FPDF (Helvetica/Times/Courier) usam a codificação
 * Windows-1252. Convertemos o texto UTF-8 para ela e trocamos antes os
 * símbolos que não existem nessa tabela (como setas) por equivalentes ASCII.
 */
function pdf_texto(?string $texto): string
{
    $texto = strtr($texto ?? '', ['→' => '->', '←' => '<-', '⇒' => '=>', '⇐' => '<=']);
    return mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
}

/** Redimensiona a imagem para no máx. 900px de largura e salva um JPEG temporário. */
function pdf_preparar_imagem(string $caminho): ?array
{
    $info = @getimagesize($caminho);
    if (!$info) {
        return null;
    }
    $origem = match ($info[2]) {
        IMAGETYPE_PNG  => @imagecreatefrompng($caminho),
        IMAGETYPE_JPEG => @imagecreatefromjpeg($caminho),
        default        => false,
    };
    if (!$origem) {
        return null;
    }

    [$w, $h] = $info;
    $escala = min(1, PDF_MAX_LARGURA_IMG / $w);
    $nw = (int) round($w * $escala);
    $nh = (int) round($h * $escala);

    $destino = imagecreatetruecolor($nw, $nh);
    imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255)); // fundo p/ PNG transparente
    imagecopyresampled($destino, $origem, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $temporario = sys_get_temp_dir() . '/rets_' . bin2hex(random_bytes(8)) . '.jpg';
    imagejpeg($destino, $temporario, 82);
    imagedestroy($origem);
    imagedestroy($destino);

    return ['arquivo' => $temporario, 'w' => $nw, 'h' => $nh];
}

function gerar_pdf_relatorio(array $relatorio, array $passos, array $evidencias): FPDF
{
    $pdf = new FPDF('P', 'pt', 'A4');
    $pdf->SetMargins(PDF_MARGEM, PDF_MARGEM, PDF_MARGEM);
    $pdf->SetAutoPageBreak(true, PDF_MARGEM);
    $pdf->SetTitle(pdf_texto($relatorio['titulo']));
    $pdf->SetCreator('RETS');
    $pdf->AddPage();

    $larguraUtil = $pdf->GetPageWidth() - PDF_MARGEM * 2;
    $alturaUtilMax = $pdf->GetPageHeight() - PDF_MARGEM * 2;

    $cor = fn (array $rgb) => $pdf->SetTextColor(...$rgb);
    $escuro = [15, 23, 42];
    $cinza = [90, 100, 120];

    $paragrafo = function (string $texto, float $tamanho = 10, array $rgb = [40, 40, 40]) use ($pdf, $cor): void {
        $pdf->SetFont('Helvetica', '', $tamanho);
        $cor($rgb);
        $pdf->MultiCell(0, $tamanho * 1.3, pdf_texto($texto !== '' ? $texto : '—'));
        $pdf->Ln(6);
    };

    $secao = function (string $titulo) use ($pdf, $cor, $escuro): void {
        if ($pdf->GetY() + 40 > $pdf->GetPageHeight() - PDF_MARGEM) {
            $pdf->AddPage();
        }
        $pdf->Ln(6);
        $pdf->SetFont('Helvetica', 'B', 11);
        $cor($escuro);
        $pdf->Cell(0, 16, pdf_texto($titulo), 0, 1);
        $pdf->Ln(2);
    };

    // Cabeçalho
    $pdf->SetFont('Helvetica', 'B', 18);
    $cor($escuro);
    $pdf->Cell(0, 22, pdf_texto('Relatório de Evidências — RETS'), 0, 1);
    $pdf->SetDrawColor(226, 232, 240);
    $pdf->Line(PDF_MARGEM, $pdf->GetY() + 4, PDF_MARGEM + $larguraUtil, $pdf->GetY() + 4);
    $pdf->Ln(18);

    $pdf->SetFont('Helvetica', 'B', 15);
    $pdf->MultiCell(0, 19, pdf_texto($relatorio['titulo']));
    $pdf->Ln(4);

    $pdf->SetFont('Helvetica', '', 10);
    $cor($cinza);
    $pdf->MultiCell(0, 14, pdf_texto(sprintf(
        'Projeto: %s    |    Ambiente: %s · %s',
        $relatorio['projeto_nome'],
        $relatorio['sistema_operacional'],
        $relatorio['navegador']
    )));
    $pdf->MultiCell(0, 14, pdf_texto(sprintf(
        'Severidade: %s    |    Status: %s    |    Criado em: %s',
        $relatorio['severidade'],
        $relatorio['status'],
        data_br($relatorio['criado_em'], true)
    )));

    $secao('Descrição do erro');
    $paragrafo($relatorio['descricao']);

    $secao('Passos de reprodução');
    foreach ($passos as $p) {
        if ($pdf->GetY() + 60 > $pdf->GetPageHeight() - PDF_MARGEM) {
            $pdf->AddPage();
        }
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $cor($escuro);
        $pdf->MultiCell(0, 14, pdf_texto("{$p['numero']}. {$p['acao']}"));
        $pdf->Ln(2);
        $paragrafo('Esperado: ' . ($p['resultado_esperado'] ?: '—'), 9.5, [47, 125, 79]);
        $paragrafo('Obtido: ' . ($p['resultado_obtido'] ?: '—'), 9.5, [178, 59, 59]);
        $pdf->Ln(2);
    }
    if (!$passos) {
        $paragrafo('Nenhum passo cadastrado.');
    }

    $secao('Evidências');
    foreach ($evidencias as $ev) {
        if ($ev['tipo'] === 'video') {
            $paragrafo('[Vídeo anexado] ' . $ev['nome_arquivo'] . ($ev['legenda'] !== '' ? ' — ' . $ev['legenda'] : ''));
            continue;
        }

        $img = pdf_preparar_imagem(caminho_evidencia($ev));
        if (!$img) {
            $paragrafo("(não foi possível renderizar a imagem {$ev['nome_arquivo']})");
            continue;
        }

        $largura = min($larguraUtil, $img['w']);
        $altura = $img['h'] / $img['w'] * $largura;
        if ($altura > $alturaUtilMax - 30) { // imagem muito alta: reduz para caber numa página
            $altura = $alturaUtilMax - 30;
            $largura = $img['w'] / $img['h'] * $altura;
        }
        if ($pdf->GetY() + $altura + 24 > $pdf->GetPageHeight() - PDF_MARGEM) {
            $pdf->AddPage();
        }
        $pdf->Image($img['arquivo'], PDF_MARGEM, $pdf->GetY(), $largura, $altura, 'JPG');
        unlink($img['arquivo']);
        $pdf->SetY($pdf->GetY() + $altura + 6);

        if ($ev['legenda'] !== '') {
            $pdf->SetFont('Helvetica', 'I', 9);
            $cor([100, 110, 130]);
            $pdf->MultiCell(0, 12, pdf_texto($ev['legenda']));
        }
        $pdf->Ln(10);
    }
    if (!$evidencias) {
        $paragrafo('Nenhuma evidência anexada.');
    }

    return $pdf;
}
