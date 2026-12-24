"""Build TransTrop.ttf: Latin letters plus the mirrored LatinTrop marks at their Hebrew code points.

    python3 build_font.py LatinTrop.ttf LiberationSerif-Regular.ttf TransTrop.ttf

Only the marks come from LatinTrop; its Latin letters are Times New Roman and must not be used.
"""
import sys
from fontTools.ttLib import TTFont
from fontTools import subset
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.feaLib.builder import addOpenTypeFeaturesFromString
SRC,BASE,OUT=sys.argv[1:4]
# LatinTrop glyph -> Unicode code point(s). U+05AE is the code point Hebrew Bible texts use for zarqa.
MAP={'etnachta':[0x591],'segol':[0x592],'shalshalet':[0x593],'katon':[0x594],'zakefgadol':[0x595],'tipcha':[0x596],
'revii':[0x597],'zarka':[0x5AE,0x598],'pashta':[0x599],'ytiv':[0x59A],'tevir':[0x59B],'veazla':[0x59C],'gershayim':[0x59E],
'karneifarah':[0x59F],'tlishagedala':[0x5A0],'pazer':[0x5A1],'munach':[0x5A3],'mapach':[0x5A4],'mercha':[0x5A5],
'merchachefulah':[0x5A6],'darga':[0x5A7],'kadma':[0x5A8],'tlishaketana':[0x5A9],'yarechbenyomo':[0x5AA],'sofpasuk':[0x5BD]}
lt=TTFont(SRC); f=TTFont(BASE)
o=subset.Options(); o.layout_features=[]; o.hinting=False; o.name_IDs=['*']; o.notdef_outline=True; o.glyph_names=True; o.legacy_kern=True; o.drop_tables+=['GSUB','GPOS','GDEF']
s=subset.Subsetter(o); s.populate(unicodes=[*range(0x20,0x7f),*range(0xa0,0x250),0x259,*range(0x2b0,0x370),*range(0x1e00,0x1f00),*range(0x2010,0x2040),0x20ac,0x2122,0x25cc,0x5c3]); s.subset(f)
paseq=lt.getBestCmap()[0x5C0]
gs=lt.getGlyphSet(); cm=lt.getBestCmap(); marks=[]
for name,cps in MAP.items():
    pen=TTGlyphPen(None); src=gs[name]
    from fontTools.pens.transformPen import TransformPen
    g=lt['glyf'][name]; w=lt['hmtx'][name][0]
    # give every mark zero width; the two that LatinTrop made spacing are pulled back over the letter
    dx=-(g.xMin+g.xMax)//2-450 if w>10 else 0
    from fontTools.pens.recordingPen import DecomposingRecordingPen
    r=DecomposingRecordingPen(gs); src.draw(r); r.replay(TransformPen(pen,(1,0,0,1,dx,0)))
    n='trop_'+name; gl=pen.glyph(); f.setGlyphOrder(f.getGlyphOrder()+[n] if n not in f.getGlyphOrder() else f.getGlyphOrder())
    f['glyf'][n]=gl; gl.recalcBounds(f['glyf']); f['hmtx'][n]=(0,gl.xMin)
    marks.append((n,(gl.xMin+gl.xMax)//2,gl.yMin>0))
    for t in f['cmap'].tables:
        if t.isUnicode():
            for cp in cps: t.cmap[cp]=n
pen=TTGlyphPen(None); r=DecomposingRecordingPen(gs); gs[paseq].draw(r); r.replay(pen); gl=pen.glyph()
f.setGlyphOrder(f.getGlyphOrder()+['paseq']); f['glyf']['paseq']=gl; gl.recalcBounds(f['glyf']); f['hmtx']['paseq']=(420,gl.xMin)
for t in f['cmap'].tables:
    if t.isUnicode(): t.cmap[0x5C0]='paseq'
# anchors: centre each mark on the letter it follows
fea=['languagesystem DFLT dflt;','languagesystem latn dflt;','languagesystem hebr dflt;']
for n,x,up in marks: fea.append(f'markClass {n} <anchor {x} 0> @{"UP" if up else "DOWN"};')
fea.append('feature mark { lookup L {')
bc=f.getBestCmap(); done=set()
import unicodedata as U
for cp,g in bc.items():
    if g in done or (U.category(chr(cp))[0] not in 'LN' and cp!=0x25cc) or g.startswith('trop_'): continue
    gl=f['glyf'][g]
    if gl.numberOfContours==0: continue
    c=(gl.xMin+gl.xMax)//2; done.add(g); fea.append(f'pos base {g} <anchor {c} 0> mark @UP <anchor {c} 0> mark @DOWN;')
fea.append('} L; } mark;')
addOpenTypeFeaturesFromString(f,'\n'.join(fea))
names={0:'Latin letters: digitized data copyright (c) 2010 Google Corporation; copyright (c) 2012 Red Hat, Inc. Cantillation marks: copyright (c) 2010 Jonathan Salzedo. Modifications: copyright (c) 2026 the Open Siddur Project.',
1:'TransTrop',2:'Regular',3:'1.001;OpenSiddur;TransTrop-Regular',4:'TransTrop',5:'Version 1.001',6:'TransTrop-Regular',
10:'Latin letters with mirrored Masoretic cantillation marks at their Hebrew Unicode code points, for cantillated text in left-to-right scripts. Marks from LatinTrop by Jonathan Salzedo; letters from an SIL OFL serif font.',
11:'https://opensiddur.org',13:'This Font Software is licensed under the SIL Open Font License, Version 1.1. This license is available with a FAQ at: https://openfontlicense.org',14:'https://openfontlicense.org'}
f['name'].names=[]
for i,v in names.items(): f['name'].setName(v,i,3,1,0x409)
f['OS/2'].achVendID='OSPJ'; f['head'].fontRevision=1.001
h,o2=f['hhea'],f['OS/2']; h.ascent=o2.usWinAscent=o2.sTypoAscender=2140; h.descent=o2.sTypoDescender=-800; o2.usWinDescent=800; h.lineGap=o2.sTypoLineGap=0
f.save(OUT); print(len(f.getGlyphOrder()),'glyphs;',len(marks),'marks')
print(f['name'].getDebugName(4),f['name'].getDebugName(5))
