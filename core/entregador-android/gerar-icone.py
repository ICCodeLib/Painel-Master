#!/usr/bin/env python3
"""Gera o ícone do Master Entregas (moto de entrega com baú, fundo laranja da marca)
em res/mipmap-*/ic_launcher.png + ic_launcher-512.png. Requer Pillow: python3 gerar-icone.py"""
from PIL import Image, ImageDraw
import math

S = 4  # supersample
W = 1024
def C(hexs): return tuple(int(hexs[i:i+2],16) for i in (1,3,5)) + (255,)
ORANGE = C("#FF6A00"); ORANGE_D = C("#E85D00"); WHITE = C("#FFFFFF")
DARK = C("#1F2937"); DARK2 = C("#111827"); GRAY = C("#E5E7EB")

img = Image.new("RGBA", (W*S, W*S), (0,0,0,0))
d = ImageDraw.Draw(img)
def sc(v): return v*S
def rr(box, rad, fill=None, outline=None, width=1):
    d.rounded_rectangle([sc(box[0]),sc(box[1]),sc(box[2]),sc(box[3])], radius=sc(rad),
                        fill=fill, outline=outline, width=int(sc(width)))
def line(pts, fill, width, joint="curve"):
    d.line([(sc(x),sc(y)) for x,y in pts], fill=fill, width=int(sc(width)), joint=joint)
    # round caps
    for x,y in (pts[0], pts[-1]):
        r = width/2
        d.ellipse([sc(x-r),sc(y-r),sc(x+r),sc(y+r)], fill=fill)
def poly(pts, fill):
    d.polygon([(sc(x),sc(y)) for x,y in pts], fill=fill)
def circ(cx, cy, r, fill=None, outline=None, width=1):
    d.ellipse([sc(cx-r),sc(cy-r),sc(cx+r),sc(cy+r)], fill=fill, outline=outline, width=int(sc(width)))
def arc(box, a0, a1, fill, width):
    d.arc([sc(box[0]),sc(box[1]),sc(box[2]),sc(box[3])], a0, a1, fill=fill, width=int(sc(width)))

# fundo da marca: quadrado arredondado laranja (gradiente vertical simples)
bg = Image.new("RGBA", (W*S, W*S), (0,0,0,0))
bd = ImageDraw.Draw(bg)
for y in range(W*S):
    t = y/(W*S)
    col = tuple(int(ORANGE[i]*(1-t) + ORANGE_D[i]*t) for i in range(3)) + (255,)
    bd.line([(0,y),(W*S,y)], fill=col)
mask = Image.new("L", (W*S, W*S), 0)
ImageDraw.Draw(mask).rounded_rectangle([0,0,W*S-1,W*S-1], radius=sc(220), fill=255)
img.paste(bg, (0,0), mask)
d = ImageDraw.Draw(img)

# linhas de velocidade (esquerda, atrás do baú)
for (x0,x1,y) in [(70,190,300),(50,215,375),(80,185,450)]:
    line([(x0,y),(x1,y)], WHITE, 34)

REAR = (320, 715); FRONT = (745, 715); WR = 138

# escapamento (atrás da roda traseira)
line([(430,780),(640,745)], GRAY, 40)
line([(430,780),(520,765)], DARK, 40)

# quadro / motor
poly([(485,615),(605,600),(630,715),(525,745),(470,695)], DARK)          # bloco do motor
line([(320,715),(485,615)], DARK, 44)                                       # balança traseira
poly([(455,545),(575,520),(655,560),(600,650),(500,655),(450,610)], WHITE) # carenagem lateral

# baú de entrega
line([(300,500),(320,640)], DARK, 36)                                       # suporte do baú
line([(395,505),(430,615)], DARK, 36)
rr((185,255,445,485), 48, fill=WHITE)
rr((185,255,445,345), 48, fill=DARK)                                        # tampa do baú
d.rectangle([sc(185),sc(310),sc(445),sc(345)], fill=DARK)
rr((262,385,368,425), 20, fill=ORANGE)                                      # fecho/adesivo
circ(315, 405, 13, fill=WHITE)

# banco
line([(425,525),(560,500)], DARK2, 56)
# tanque
poly([(540,540),(595,452),(695,468),(680,540),(595,558)], WHITE)
line([(590,498),(672,510)], ORANGE, 24)

# garfo dianteiro + guidão + espelho
line([(665,455),(745,715)], DARK, 44)
line([(690,470),(760,700)], WHITE, 24)
line([(665,455),(620,380)], DARK, 38)                                       # mesa/guidão sobe
line([(620,380),(565,372)], DARK2, 36)                                      # manopla
line([(632,392),(665,320)], DARK, 22)                                       # haste do espelho
rr((640,272,712,330), 26, fill=DARK2)
rr((652,284,700,318), 18, fill=GRAY)
# farol
circ(700, 478, 34, fill=WHITE, outline=DARK, width=14)

# para-lamas
arc((FRONT[0]-WR-28, FRONT[1]-WR-28, FRONT[0]+WR+28, FRONT[1]+WR+28), 195, 330, WHITE, 34)
arc((REAR[0]-WR-28, REAR[1]-WR-28, REAR[0]+WR+28, REAR[1]+WR+28), 180, 300, WHITE, 34)

# rodas: pneu escuro, aro branco, raios, cubo laranja
for (cx,cy) in (REAR, FRONT):
    circ(cx, cy, WR, fill=DARK2)
    circ(cx, cy, WR-46, fill=ORANGE)       # fundo (transparência visual do aro)
    # re-pinta fundo com a cor do ícone aproximada: usa laranja médio
    circ(cx, cy, WR-58, outline=WHITE, width=26)
    for ang in range(0, 360, 60):
        x = cx + (WR-70)*math.cos(math.radians(ang)); y = cy + (WR-70)*math.sin(math.radians(ang))
        line([(cx,cy),(x,y)], WHITE, 20)
    circ(cx, cy, 34, fill=WHITE)
    circ(cx, cy, 16, fill=DARK2)

# chão
line([(150,885),(880,885)], WHITE, 30)

img = img.resize((W,W), Image.LANCZOS)
import os
base = os.path.dirname(os.path.abspath(__file__))
for dens, px in {'mdpi':48,'hdpi':72,'xhdpi':96,'xxhdpi':144,'xxxhdpi':192}.items():
    img.resize((px,px), Image.LANCZOS).save(os.path.join(base, 'res', f'mipmap-{dens}', 'ic_launcher.png'))
img.resize((512,512), Image.LANCZOS).save(os.path.join(base, 'ic_launcher-512.png'))
print('icones Master Entregas gerados (mipmap + 512)')
