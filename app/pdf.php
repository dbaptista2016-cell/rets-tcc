<?php
// RF04/RF05 — compila o relatório num PDF estruturado, gerado no servidor
// com a biblioteca FPDF: cabeçalho com projeto, ambiente, autor, severidade
// e status; descrição e pré-condições; passos com status, resultado
// esperado x obtido e, logo abaixo de cada passo, as evidências anexadas
// a ele (com legenda); por fim as evidências gerais do relatório.
// RNF06 — imagens são reduzidas (GD) antes de entrar no PDF para manter a
// geração rápida mesmo com várias evidências.
// Vídeo não roda dentro de PDF: ele entra como um bloco com nome, legenda,
// link para o vídeo no sistema (exige login) e um QR code com o mesmo link,
// para quem estiver com o PDF impresso abrir pelo celular.

declare(strict_types=1);

require_once __DIR__ . '/../lib/fpdf/fpdf.php';
require_once __DIR__ . '/../lib/qrcode/qrcode.php';

const PDF_MARGEM = 48;
const PDF_MAX_LARGURA_IMG = 900;
const PDF_ALTURA_MAX_IMG = 330; // em pt: até ~2 evidências por página

const PDF_COR_STATUS_PASSO = [
    'Não executado' => [100, 116, 139],
    'Sucesso'       => [4, 120, 87],
    'Falha'         => [185, 28, 28],
    'Bloqueado'     => [180, 83, 9],
];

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

/** FPDF com rodapé (data de geração e "página X de Y") em todas as páginas. */
class PdfRelatorio extends FPDF
{
    public string $rodape = '';

    public function Footer(): void
    {
        $this->SetY(-30);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(120, 130, 150);
        $this->Cell(0, 10, $this->rodape, 0, 0, 'L');
        $this->Cell(0, 10, pdf_texto('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    /** Desenha um QR code do texto informado, com o canto superior esquerdo em (x, y). */
    public function QrCode(string $texto, float $x, float $y, float $tamanho): void
    {
        $codigo = (new QRcode($texto, 'M'))->getBarcodeArray();
        $modulos = $codigo['num_rows'] + 8; // 4 módulos de margem branca de cada lado
        $lado = $tamanho / $modulos;
        $this->SetFillColor(0, 0, 0);
        foreach ($codigo['bcode'] as $linha => $colunas) {
            foreach ($colunas as $coluna => $preto) {
                if ($preto) {
                    $this->Rect($x + ($coluna + 4) * $lado, $y + ($linha + 4) * $lado, $lado, $lado, 'F');
                }
            }
        }
    }
}

/**
 * @param string $urlBase endereço do sistema (ex.: https://rets-tcc.alwaysdata.net),
 *                        usado nos links dos vídeos.
 */
function gerar_pdf_relatorio(array $relatorio, array $passos, array $evidencias, string $urlBase): FPDF
{
    $pdf = new PdfRelatorio('P', 'pt', 'A4');
    $pdf->rodape = pdf_texto('Gerado pelo RETS em ' . date('d/m/Y H:i'));
    $pdf->AliasNbPages();
    $pdf->SetMargins(PDF_MARGEM, PDF_MARGEM, PDF_MARGEM);
    $pdf->SetAutoPageBreak(true, PDF_MARGEM);
    $pdf->SetTitle(pdf_texto($relatorio['titulo']));
    $pdf->SetAuthor(pdf_texto($relatorio['autor_nome']));
    $pdf->SetCreator('RETS');
    $pdf->AddPage();

    $larguraUtil = $pdf->GetPageWidth() - PDF_MARGEM * 2;
    $limiteY = $pdf->GetPageHeight() - PDF_MARGEM;

    $cor = fn (array $rgb) => $pdf->SetTextColor(...$rgb);
    $escuro = [15, 23, 42];
    $cinza = [90, 100, 120];
    $numeroEvidencia = 0;

    $garantirEspaco = function (float $altura) use ($pdf, $limiteY): void {
        if ($pdf->GetY() + $altura > $limiteY) {
            $pdf->AddPage();
        }
    };

    $paragrafo = function (string $texto, float $tamanho = 10, array $rgb = [40, 40, 40]) use ($pdf, $cor): void {
        $pdf->SetFont('Helvetica', '', $tamanho);
        $cor($rgb);
        $pdf->MultiCell(0, $tamanho * 1.3, pdf_texto($texto !== '' ? $texto : '—'));
        $pdf->Ln(4);
    };

    // $espaco: altura mínima que o início da seção precisa para não ficar sozinho no pé da página.
    $secao = function (string $titulo, float $espaco = 60) use ($pdf, $cor, $escuro, $garantirEspaco, $larguraUtil): void {
        $garantirEspaco($espaco);
        $pdf->Ln(8);
        $pdf->SetFont('Helvetica', 'B', 12);
        $cor($escuro);
        $pdf->Cell(0, 16, pdf_texto($titulo), 0, 1);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->Line(PDF_MARGEM, $pdf->GetY() + 1, PDF_MARGEM + $larguraUtil, $pdf->GetY() + 1);
        $pdf->Ln(7);
    };

    // Uma evidência: imagem com legenda numerada, ou bloco do vídeo com link e QR code.
    $evidencia = function (array $ev, float $recuo) use ($pdf, $cor, $garantirEspaco, $larguraUtil, $limiteY, $urlBase, &$numeroEvidencia): void {        $numeroEvidencia++;
        $x = PDF_MARGEM + $recuo;
        $largura = $larguraUtil - $recuo;
        $legenda = sprintf('Evidência %d%s (%s)', $numeroEvidencia, $ev['legenda'] !== '' ? ': ' . $ev['legenda'] : '', $ev['nome_arquivo']);

        if ($ev['tipo'] === 'video') {
            $url = $urlBase . '/arquivo.php?id=' . $ev['id'];
            $qr = 78;
            $garantirEspaco($qr + 12);
            $y = $pdf->GetY();
            $pdf->SetFillColor(241, 245, 249);
            $pdf->Rect($x, $y, $largura, $qr + 4, 'F');
            $pdf->QrCode($url, $x + 2, $y + 2, $qr);

            $xTexto = $x + $qr + 10;
            $pdf->SetXY($xTexto, $y + 10);
            $pdf->SetFont('Helvetica', 'B', 9.5);
            $cor([15, 23, 42]);
            $pdf->MultiCell($largura - $qr - 16, 12, pdf_texto("Vídeo — $legenda"));
            $pdf->SetX($xTexto);
            $pdf->SetFont('Helvetica', '', 8.5);
            $cor([90, 100, 120]);
            $pdf->MultiCell($largura - $qr - 16, 11, pdf_texto(sprintf(
                'Vídeo não pode ser reproduzido dentro do PDF (%s). Assista no sistema pelo link ou pelo QR code (exige login):',
                formatar_bytes((int) $ev['tamanho_bytes'])
            )));
            $pdf->SetX($xTexto);
            $pdf->SetFont('Helvetica', 'U', 8.5);
            $cor([29, 78, 216]);
            $pdf->Cell($largura - $qr - 16, 12, pdf_texto($url), 0, 1, 'L', false, $url);
            $pdf->SetY(max($pdf->GetY(), $y + $qr + 4) + 10);
            return;
        }

        $img = pdf_preparar_imagem(caminho_evidencia($ev));
        if (!$img) {
            $pdf->SetX($x);
            $pdf->SetFont('Helvetica', 'I', 9);
            $pdf->MultiCell($largura, 12, pdf_texto("(não foi possível renderizar a imagem {$ev['nome_arquivo']})"));
            return;
        }

        $w = min($largura, $img['w']);
        $h = $img['h'] / $img['w'] * $w;
        // Imagem muito alta, ou que não cabe no resto da página (mas sobra um
        // espaço razoável): reduz mantendo a proporção, em vez de pular de página.
        $sobra = $limiteY - $pdf->GetY() - 30;
        $alturaMax = $sobra >= 200 ? min(PDF_ALTURA_MAX_IMG, $sobra) : PDF_ALTURA_MAX_IMG;
        if ($h > $alturaMax) {
            $h = $alturaMax;
            $w = $img['w'] / $img['h'] * $h;
        }
        $garantirEspaco($h + 30);
        $pdf->SetDrawColor(203, 213, 225);
        $pdf->Image($img['arquivo'], $x, $pdf->GetY(), $w, $h, 'JPG');
        $pdf->Rect($x, $pdf->GetY(), $w, $h);
        unlink($img['arquivo']);
        $pdf->SetY($pdf->GetY() + $h + 4);

        $pdf->SetX($x);
        $pdf->SetFont('Helvetica', 'I', 8.5);
        $cor([90, 100, 120]);
        $pdf->MultiCell($largura, 11, pdf_texto($legenda));
        $pdf->Ln(10);
    };

    // ---------- Cabeçalho ----------
    $pdf->SetFont('Helvetica', 'B', 9);
    $cor($cinza);
    $pdf->Cell(0, 12, pdf_texto('RETS — RELATÓRIO DE EVIDÊNCIAS DE TESTE  ·  Nº ' . $relatorio['id']), 0, 1);
    $pdf->Ln(4);
    $pdf->SetFont('Helvetica', 'B', 16);
    $cor($escuro);
    $pdf->MultiCell(0, 20, pdf_texto($relatorio['titulo']));
    $pdf->Ln(8);

    // Quadro de identificação: rótulo/valor em duas colunas.
    $campos = [
        ['Projeto', $relatorio['projeto_nome'], 'Severidade', $relatorio['severidade']],
        ['Ambiente', $relatorio['sistema_operacional'] . ' · ' . $relatorio['navegador'], 'Status', $relatorio['status']],
        ['Autor', $relatorio['autor_nome'], 'Criado em', data_br($relatorio['criado_em'], true)],
    ];
    $rotulo = 62;
    $valor = $larguraUtil / 2 - $rotulo;
    $pdf->SetDrawColor(203, 213, 225);
    foreach ($campos as [$r1, $v1, $r2, $v2]) {
        foreach ([[$r1, $v1], [$r2, $v2]] as $i => [$r, $v]) {
            $pdf->SetFillColor(241, 245, 249);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $cor($cinza);
            $pdf->Cell($rotulo, 18, pdf_texto($r), 1, 0, 'L', true);
            $pdf->SetFont('Helvetica', '', 9);
            $cor($escuro);
            $pdf->Cell($valor, 18, pdf_texto(mb_strimwidth($v, 0, 48, '…')), 1, $i === 1 ? 1 : 0);
        }
    }

    $secao('Descrição do erro');
    $paragrafo($relatorio['descricao']);

    $secao('Pré-condições');
    $paragrafo($relatorio['pre_condicoes']);

    // ---------- Passos, cada um seguido das suas evidências ----------
    $grupos = agrupar_evidencias_por_passo($evidencias);
    $secao('Passos de reprodução');
    foreach ($passos as $p) {
        $garantirEspaco(80);
        $status = $p['status'];
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $cor($escuro);
        $pdf->Cell($larguraUtil - 90, 15, pdf_texto("Passo {$p['numero']}"), 0, 0);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFillColor(...PDF_COR_STATUS_PASSO[$status]);
        $pdf->Cell(90, 15, pdf_texto(mb_strtoupper($status, 'UTF-8')), 0, 1, 'C', true);
        $pdf->Ln(3);
        $paragrafo($p['acao'], 10, [30, 41, 59]);

        $meia = ($larguraUtil - 8) / 2;
        $y = $pdf->GetY();
        $pdf->SetFont('Helvetica', '', 9);
        $alturaTexto = fn (string $t) => max(1, ceil($pdf->GetStringWidth(pdf_texto($t)) / ($meia - 14)) + substr_count($t, "\n")) * 12 + 18;
        $esperado = $p['resultado_esperado'] ?: '—';
        $obtido = $p['resultado_obtido'] ?: '—';
        $h = max($alturaTexto($esperado), $alturaTexto($obtido));
        $garantirEspaco($h);
        $y = $pdf->GetY();
        foreach ([[PDF_MARGEM, 'Esperado', $esperado, [236, 253, 245], [6, 95, 70]], [PDF_MARGEM + $meia + 8, 'Obtido', $obtido, [254, 242, 242], [153, 27, 27]]] as [$x, $titulo, $texto, $fundo, $tinta]) {
            $pdf->SetFillColor(...$fundo);
            $pdf->Rect($x, $y, $meia, $h, 'F');
            $pdf->SetXY($x + 7, $y + 5);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $cor($tinta);
            $pdf->Cell($meia - 14, 11, pdf_texto($titulo), 0, 2);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->MultiCell($meia - 14, 12, pdf_texto($texto));
        }
        $pdf->SetY($y + $h + 8);

        foreach ($grupos[(int) $p['id']] ?? [] as $ev) {
            $evidencia($ev, 14);
        }
        $pdf->Ln(6);
    }
    if (!$passos) {
        $paragrafo('Nenhum passo cadastrado.');
    }

    $secao('Evidências gerais', empty($grupos[0]) ? 60 : 260);
    foreach ($grupos[0] ?? [] as $ev) {
        $evidencia($ev, 0);
    }
    if (empty($grupos[0])) {
        $paragrafo('Nenhuma evidência geral (as evidências deste relatório estão anexadas aos passos).', 9.5, $cinza);
    }

    return $pdf;
}
