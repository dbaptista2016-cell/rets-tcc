<?php
// Dados de demonstração: 1 usuário, 1 projeto, 2 ambientes e 3 relatórios
// (cada um com passos e uma evidência de imagem anexada ao passo em que o
// erro aparece). Chamado pelo instalar.php.

declare(strict_types=1);

/**
 * Gera um PNG simples (retângulo colorido + rótulo) em storage/evidencias
 * e devolve o nome do arquivo e o tamanho, para popular as evidências de
 * exemplo sem depender de arquivos externos.
 */
function gerar_imagem_exemplo(string $rotulo, string $corHex): array
{
    $l = 640;
    $a = 360;
    $img = imagecreatetruecolor($l, $a);
    [$r, $g, $b] = sscanf($corHex, '#%02x%02x%02x');
    imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));

    $linha = imagecolorallocatealpha($img, 0, 0, 0, 100);
    for ($y = 0; $y < $a; $y += 24) {
        imageline($img, 0, $y, $l, $y, $linha);
    }

    $branco = imagecolorallocate($img, 255, 255, 255);
    $fonte = 'C:/Windows/Fonts/segoeui.ttf';
    $fonteNegrito = 'C:/Windows/Fonts/segoeuib.ttf';
    if (is_file($fonte) && is_file($fonteNegrito) && function_exists('imagettftext')) {
        $centralizar = function (string $texto, string $arq, float $tam, int $y) use ($img, $l, $branco): void {
            $caixa = imagettfbbox($tam, 0, $arq, $texto);
            $x = (int) (($l - ($caixa[2] - $caixa[0])) / 2);
            imagettftext($img, $tam, 0, $x, $y, $branco, $arq, $texto);
        };
        $centralizar($rotulo, $fonteNegrito, 20, (int) ($a / 2) - 6);
        $centralizar('evidência de exemplo — RETS', $fonte, 11.5, (int) ($a / 2) + 24);
    } else {
        imagestring($img, 5, (int) (($l - strlen($rotulo) * 9) / 2), (int) ($a / 2) - 16, $rotulo, $branco);
    }

    $arquivo = bin2hex(random_bytes(16)) . '.png';
    $caminho = config('pasta_evidencias') . '/' . $arquivo;
    imagepng($img, $caminho);
    imagedestroy($img);

    return [$arquivo, filesize($caminho)];
}

function popular_demonstracao(): void
{
    $pdo = db();

    $autor = criar_usuario('Analista de QA (demo)', DEMO_EMAIL, DEMO_SENHA);

    $projeto = salvar_projeto(null, 'Portal do Cliente', 'Sistema web de autoatendimento para clientes.');
    $ambienteWin = salvar_ambiente(null, 'Windows 11', 'Chrome 127');
    $ambienteMac = salvar_ambiente(null, 'macOS Sonoma', 'Safari 17');

    $relatorios = [
        [
            'dados' => [
                'titulo' => 'Erro 500 ao gerar relatório financeiro',
                'descricao' => 'Ao filtrar o relatório financeiro por um período longo, o sistema retorna erro 500.',
                'pre_condicoes' => 'Usuário logado com perfil financeiro; base com lançamentos dos últimos 12 meses.',
                'severidade' => 'Alta', 'status' => 'Pendente', 'projeto_id' => $projeto, 'ambiente_id' => $ambienteWin,
            ],
            'passos' => [
                ['Acessar o menu Financeiro > Relatórios', 'A tela de filtros do relatório é exibida', 'A tela de filtros foi exibida', 'Sucesso'],
                ['Selecionar o período de 12 meses e confirmar', 'O relatório é gerado em até 5 segundos', 'O sistema retorna erro 500 após ~2 segundos', 'Falha'],
            ],
            'evidencia' => ['Erro 500', '#b23b3b', 'erro-500.png', 'Print da tela de erro 500 retornada pelo servidor'],
        ],
        [
            'dados' => [
                'titulo' => 'Botão de login não responde no mobile',
                'descricao' => 'Em resolução mobile, o botão Entrar não é clicável.',
                'pre_condicoes' => 'Navegador em modo responsivo com 375px de largura; usuário deslogado.',
                'severidade' => 'Crítica', 'status' => 'Reprovado', 'projeto_id' => $projeto, 'ambiente_id' => $ambienteMac,
            ],
            'passos' => [
                ['Abrir a tela de login em resolução mobile (375px de largura)', 'O botão Entrar fica visível e clicável', 'O botão renderiza fora da área visível da tela', 'Falha'],
            ],
            'evidencia' => ['Login mobile quebrado', '#b8862b', 'login-mobile.png', 'Botão Entrar fora da área visível em 375px'],
        ],
        [
            'dados' => [
                'titulo' => 'Layout quebrado na tela de cadastro',
                'descricao' => 'Campos do formulário de cadastro se sobrepõem em telas menores.',
                'pre_condicoes' => 'Tela de cadastro aberta em janela com menos de 1024px de largura.',
                'severidade' => 'Média', 'status' => 'Corrigido', 'projeto_id' => $projeto, 'ambiente_id' => $ambienteWin,
            ],
            'passos' => [
                ['Preencher o formulário de cadastro com todos os campos obrigatórios', 'Campos alinhados em grid de 2 colunas', 'Campos sobrepostos em telas com menos de 1024px', 'Falha'],
            ],
            'evidencia' => ['Layout quebrado', '#2f7d4f', 'cadastro-layout.png', 'Campos sobrepostos no formulário de cadastro'],
        ],
    ];

    foreach ($relatorios as $r) {
        $id = salvar_relatorio(null, $r['dados'], $autor);
        $passoComFalha = null;
        foreach ($r['passos'] as [$acao, $esperado, $obtido, $status]) {
            $passoId = adicionar_passo($id, $acao, $esperado, $obtido, $status);
            if ($status === 'Falha') {
                $passoComFalha = $passoId;
            }
        }
        [$rotulo, $cor, $nomeOriginal, $legenda] = $r['evidencia'];
        [$arquivo, $tamanho] = gerar_imagem_exemplo($rotulo, $cor);
        salvar_evidencia($id, $passoComFalha, 'imagem', $legenda, $nomeOriginal, 'image/png', $arquivo, $tamanho);
    }
}
