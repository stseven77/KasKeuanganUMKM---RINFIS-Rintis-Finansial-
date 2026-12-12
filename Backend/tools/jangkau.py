#!/usr/bin/env python3
"""Keterjangkauan: dari titik masuk nyata (berkas di luar app/) telusuri graf pemanggilan ke dalam app/.
Metode / kelas yang tidak terjangkau = kode mati (termasuk yang hanya dipanggil oleh sesama kode mati)."""
import sys, os
root = sys.argv[1]
sys.argv = [sys.argv[0], root]
import phpscan
srcs, classes, called, unresolved, problems, unused = phpscan.run()

# peta (berkas, baris) -> simpul pemanggil
def node_at(rel, line):
    for fq, ci in classes.items():
        if ci.src.rel != rel:
            continue
        for name, m in ci.methods.items():
            a = ci.src.line_of(m['body'][0]); b = ci.src.line_of(m['body'][1])
            sig = m['line']
            if sig <= line <= b:
                return (fq, name)
        return (fq, None)   # di dalam kelas tetapi di luar metode (properti, dsb.)
    return None            # berkas non-app = titik masuk

edges = {}   # simpul -> set(callee)
roots = set()
for (fq, meth), locs in called.items():
    callee = (fq, meth)
    for rel, line in locs:
        caller = node_at(rel, line)
        if caller is None:
            roots.add(callee)
        else:
            edges.setdefault(caller, set()).add(callee)

# konstruktor ikut hidup bila kelasnya diinstansiasi dari simpul hidup -> sudah tertangani sebagai edge
reach, stack = set(), list(roots)
while stack:
    n = stack.pop()
    if n in reach: continue
    reach.add(n)
    stack.extend(edges.get(n, ()))

mati = []
for fq, ci in sorted(classes.items()):
    for name in ci.methods:
        if (fq, name) not in reach:
            mati.append((ci.short, name))
kelas_mati = [ci.short for fq, ci in sorted(classes.items()) if not any((fq, m) in reach for m in ci.methods)]

print(f"titik masuk (panggilan dari luar app/): {len(roots)} metode")
print(f"metode terjangkau: {len([1 for fq,ci in classes.items() for m in ci.methods if (fq,m) in reach])} / {sum(len(c.methods) for c in classes.values())}")
print(f"kelas terjangkau : {len(classes) - len(kelas_mati)} / {len(classes)}")
print("\nMETODE TIDAK TERJANGKAU:", mati if mati else "tidak ada")
print("KELAS TIDAK TERJANGKAU :", kelas_mati if kelas_mati else "tidak ada")

if len(sys.argv) > 0 and os.environ.get('DETAIL'):
    print("\n-- titik masuk ke app/:")
    for fq, m in sorted(roots):
        print("  ", classes[fq].short + "::" + m)
