import sys, re, os
root = sys.argv[1] if len(sys.argv) > 1 else '.'
sys.argv = [sys.argv[0], root]
import phpscan
srcs, classes, called, unresolved, problems, unused = phpscan.run()

def tabel_sql(sql):
    s = re.sub(r'\s+', ' ', sql)
    tulis = set(re.findall(r'\bINSERT INTO\s+`?(\w+)', s, re.I))
    tulis |= set(re.findall(r'\bDELETE FROM\s+`?(\w+)', s, re.I))
    tulis |= set(re.findall(r'(?<!FOR )\bUPDATE\s+`?(\w+)', s, re.I))
    s2 = re.sub(r'\bDELETE FROM\s+`?\w+', ' ', s, flags=re.I)
    baca = set(re.findall(r'\bFROM\s+`?(\w+)', s2, re.I)) | set(re.findall(r'\bJOIN\s+`?(\w+)', s2, re.I))
    bad = {'select', 'dual', 'where', 'set'}
    return {t for t in baca if t.lower() not in bad}, {t for t in tulis if t.lower() not in bad}

# SQL per metode
sql_metode = {}
for fq, ci in classes.items():
    for name, m in ci.methods.items():
        a, b = m['line'], ci.src.line_of(m['body'][1])
        baca, tulis = set(), set()
        for idx, val, kind in ci.src.strings:
            ln = ci.src.line_of(idx)
            if a <= ln <= b and re.search(r'\b(SELECT|INSERT|UPDATE|DELETE)\b', val):
                r, w = tabel_sql(val[1:-1])
                baca |= r; tulis |= w
        sql_metode[(fq, name)] = (baca, tulis)

# graf
def node_at(rel, line):
    for fq, ci in classes.items():
        if ci.src.rel != rel: continue
        for name, m in ci.methods.items():
            if m['line'] <= line <= ci.src.line_of(m['body'][1]): return (fq, name)
        return (fq, None)
    return None
edges = {}
masuk_per_berkas = {}
for (fq, meth), locs in called.items():
    for rel, line in locs:
        c = node_at(rel, line)
        if c is None: masuk_per_berkas.setdefault(rel, set()).add((fq, meth))
        else: edges.setdefault(c, set()).add((fq, meth))

def jangkau(awal):
    seen, st = set(), list(awal)
    while st:
        n = st.pop()
        if n in seen: continue
        seen.add(n); st.extend(edges.get(n, ()))
    return seen

def gabung(nodes):
    b, w = set(), set()
    for n in nodes:
        r, t = sql_metode.get(n, (set(), set()))
        b |= r; w |= t
    return b, w

def fmt(s): return ', '.join(sorted(s)) if s else '-'

out = {}
# kelas
baris = ["| Kelas | Baca | Tulis |", "|---|---|---|"]
for fq, ci in sorted(classes.items(), key=lambda x: (x[1].src.rel)):
    b, w = gabung([(fq, m) for m in ci.methods])
    jenis = os.path.relpath(ci.src.rel, 'app').replace('.php', '')
    baris.append(f"| `{jenis}` | {fmt(b - w) if False else fmt(b)} | {fmt(w)} |")
out['kelas'] = '\n'.join(baris)

# endpoint
baris = ["| Endpoint | Controller | Baca | Tulis |", "|---|---|---|---|"]
for rel in sorted(masuk_per_berkas):
    if not rel.startswith('process' + os.sep): continue
    nodes = jangkau(masuk_per_berkas[rel])
    ctrl = sorted({classes[fq].short for fq, m in masuk_per_berkas[rel] if classes[fq].short.endswith('Controller')})
    b, w = gabung(nodes)
    baris.append(f"| `{os.path.relpath(rel, 'process')}` | {', '.join(ctrl) or '-'} | {fmt(b)} | {fmt(w)} |")
out['endpoint'] = '\n'.join(baris)
print(out['endpoint']); print(); print(out['kelas'])
