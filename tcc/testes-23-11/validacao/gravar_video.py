"""Grava, uma única vez, o vídeo curto do defeito do sistema de demonstração (antes da validação).
O vídeo é anexado ao passo 4 em todas as execuções da validação. Gera defeito-demo.mp4 (H.264)."""
import os, subprocess, shutil, glob
import imageio_ffmpeg
from playwright.sync_api import sync_playwright

AQUI = os.path.dirname(os.path.abspath(__file__))
TMP = os.path.join(AQUI, 'video-bruto')
shutil.rmtree(TMP, ignore_errors=True)

with sync_playwright() as p:
    nav = p.chromium.launch(channel='chrome', headless=False, slow_mo=120)
    ctx = nav.new_context(viewport={'width': 1280, 'height': 720}, record_video_dir=TMP,
                          record_video_size={'width': 1280, 'height': 720})
    pg = ctx.new_page()
    pg.goto('https://rets-tcc.alwaysdata.net/demo/'); pg.wait_for_timeout(1200)
    pg.type('#nome', 'José da Silva', delay=60)
    pg.type('#email', 'jose.silva@exemplo.com', delay=40)
    pg.type('#cidade', 'São Paulo', delay=60)
    pg.wait_for_timeout(500); pg.click('button[type=submit]')
    pg.wait_for_timeout(1500)
    pg.hover('#lista tr td:nth-child(2)'); pg.wait_for_timeout(2500)
    ctx.close(); nav.close()

webm = glob.glob(os.path.join(TMP, '*.webm'))[0]
saida = os.path.join(AQUI, 'defeito-demo.mp4')
subprocess.run([imageio_ffmpeg.get_ffmpeg_exe(), '-y', '-loglevel', 'error', '-i', webm, '-c:v', 'libx264',
                '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-an', saida], check=True)
shutil.rmtree(TMP)
print('vídeo:', saida, os.path.getsize(saida), 'bytes')
