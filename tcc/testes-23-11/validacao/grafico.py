"""Gráfico da validação: tempo de cada etapa no RETS, por execução (barras empilhadas)."""
import os, json
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt

AQUI = os.path.dirname(os.path.abspath(__file__))
r = json.load(open(os.path.join(AQUI, 'resultados', 'validacao.json'), encoding='utf-8'))
ex = r['execucoes']
ETAPAS = [('login', 'Login'), ('cadastro', 'Cadastro do relatório'), ('passos', 'Registro dos 4 passos'),
          ('evidencias', 'Envio das 4 evidências'), ('pdf', 'Exportação do PDF')]
CORES = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4']  # paleta categorical validada, ordem fixa
TINTA, TINTA2, GRADE, FUNDO = '#1f2937', '#4b5563', '#e5e7eb', '#ffffff'

plt.rcParams.update({'font.family': 'Arial', 'font.size': 11})
fig, ax = plt.subplots(figsize=(10, 5.2), dpi=200)
fig.patch.set_facecolor(FUNDO); ax.set_facecolor(FUNDO)
x = [e['execucao'] for e in ex]
base = [0] * len(ex)
for (k, nome), cor in zip(ETAPAS, CORES):
    v = [e['tempos_s'][k] for e in ex]
    ax.bar(x, v, bottom=base, width=0.62, color=cor, label=nome, edgecolor=FUNDO, linewidth=1.5)
    base = [b + y for b, y in zip(base, v)]
for xi, tot in zip(x, base):
    ax.text(xi, tot + 0.6, f'{tot:.1f} s'.replace('.', ','), ha='center', va='bottom', fontsize=10, color=TINTA)
ax.set_xticks(x); ax.set_xticklabels([str(i) for i in x], color=TINTA2)
ax.set_xlabel('Execução', color=TINTA2); ax.set_ylabel('Tempo (s)', color=TINTA2)
ax.set_ylim(0, max(base) * 1.15)
ax.yaxis.grid(True, color=GRADE, linewidth=0.8); ax.set_axisbelow(True)
for lado in ('top', 'right', 'left'):
    ax.spines[lado].set_visible(False)
ax.spines['bottom'].set_color('#9ca3af'); ax.tick_params(colors=TINTA2, length=0)
ax.legend(loc='upper center', bbox_to_anchor=(0.5, -0.14), ncol=5, frameon=False, fontsize=10, labelcolor=TINTA)
fig.tight_layout()
saida = os.path.join(AQUI, 'resultados', 'grafico-validacao.png')
fig.savefig(saida, facecolor=FUNDO)
print(saida)
