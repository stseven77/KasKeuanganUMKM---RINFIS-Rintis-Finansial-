#!/usr/bin/env python3
"""
Pemindai statis PHP untuk proyek tanpa PHP runtime.
Memakai lexer Pygments untuk memisahkan kode dari komentar / string / HTML.

Pemeriksaan:
  A. keseimbangan () [] {} per berkas
  B. inventaris kelas app/ : metode, visibilitas, static, jumlah parameter
  C. graf pemanggilan: pemanggil tiap metode (receiver dipecahkan via $this, self::, Kelas::,
     (new Kelas)->, properti bertipe, variabel hasil `new`)
  D. pemanggilan ke metode yang tidak ada / static-vs-instance salah / jumlah argumen salah
  E. rujukan kelas (new X, X::, type hint, catch, instanceof) harus resolvable via use / namespace
  F. SQL: placeholder bernama di prepare() vs kunci array execute(); placeholder dobel
     (ATTR_EMULATE_PREPARES=false melarang nama yang sama dipakai dua kali)
  G. variabel dibaca tapi tidak pernah didefinisikan dalam satu fungsi / skrip
  H. metode yang tidak pernah dipanggil (menganggur)
"""
import os, re, sys, json
from collections import defaultdict
from pygments.lexers import PhpLexer
from pygments.token import Token

ROOT = sys.argv[1] if len(sys.argv) > 1 else '.'
LEX = PhpLexer(startinline=False)

SCAN_DIRS = ['app', 'pages', 'process', 'include', 'config', 'assets']
BUILTIN_CLASSES = {
    'PDO', 'PDOException', 'PDOStatement', 'Exception', 'Throwable', 'Error', 'TypeError',
    'RuntimeException', 'InvalidArgumentException', 'DateTime', 'DateTimeImmutable', 'ArrayObject',
    'Closure', 'Google\\Client', 'self', 'static', 'parent',
}
TYPE_KEYWORDS = {
    'array', 'string', 'int', 'float', 'bool', 'void', 'mixed', 'callable', 'iterable', 'object',
    'null', 'never', 'true', 'false', 'self', 'static', 'parent', 'integer', 'boolean',
}


EXCLUDE = [x for x in os.environ.get('EXCLUDE', '').split(',') if x]


def php_files(root):
    out = []
    for d in SCAN_DIRS:
        base = os.path.join(root, d)
        for dp, _, fns in os.walk(base):
            for fn in fns:
                if fn.endswith('.php'):
                    full = os.path.join(dp, fn)
                    if any(os.path.relpath(full, root) == e for e in EXCLUDE):
                        continue
                    out.append(full)
    return sorted(out)


class Src:
    """Satu berkas: teks asli, `code` (komentar/string/HTML dikosongkan), daftar string & variabel."""

    def __init__(self, path, root):
        self.path = path
        self.rel = os.path.relpath(path, root)
        self.text = open(path, encoding='utf-8', errors='replace').read()
        self.code, self.strings, self.vars = self._lex()
        self.line_starts = [0]
        for m in re.finditer('\n', self.text):
            self.line_starts.append(m.end())

    def line_of(self, idx):
        lo, hi = 0, len(self.line_starts) - 1
        while lo < hi:
            mid = (lo + hi + 1) // 2
            if self.line_starts[mid] <= idx:
                lo = mid
            else:
                hi = mid - 1
        return lo + 1

    def _lex(self):
        text = self.text
        buf = list(text)
        strings, variables = [], []
        toks = list(LEX.get_tokens_unprocessed(text))
        i = 0
        n = len(toks)

        def blank(a, b):
            for k in range(a, b):
                if buf[k] != '\n':
                    buf[k] = ' '

        while i < n:
            idx, tt, val = toks[i]
            if tt in Token.Comment or tt is Token.Comment.Preproc and val in ('<?php', '?>'):
                if tt in Token.Comment:
                    blank(idx, idx + len(val))
                i += 1
                continue
            if tt in Token.Other:  # HTML di luar <?php ?>
                blank(idx, idx + len(val))
                i += 1
                continue
            if tt in Token.Literal.String:
                # double-quoted: kumpulkan sampai tanda kutip penutup
                if tt in Token.Literal.String.Double and val == '"':
                    j = i + 1
                    while j < n and not (toks[j][1] in Token.Literal.String.Double and toks[j][2] == '"'):
                        if toks[j][1] in Token.Name.Variable:
                            variables.append((toks[j][0], toks[j][2], True))
                        j += 1
                    end = toks[j][0] + 1 if j < n else len(text)
                    strings.append((idx, text[idx:end], 'double'))
                    blank(idx + 1, end - 1)
                    i = j + 1
                    continue
                if tt in Token.Literal.String.Heredoc:
                    j = i
                    while j < n and toks[j][1] in Token.Literal.String:
                        if toks[j][1] in Token.Name.Variable:
                            variables.append((toks[j][0], toks[j][2], True))
                        j += 1
                    end = toks[j - 1][0] + len(toks[j - 1][2])
                    strings.append((idx, text[idx:end], 'heredoc'))
                    blank(idx, end)
                    i = j
                    continue
                # single-quoted (satu token utuh) atau pecahan lain
                strings.append((idx, val, 'single'))
                if len(val) >= 2:
                    blank(idx + 1, idx + len(val) - 1)
                i += 1
                continue
            if tt in Token.Name.Variable:
                variables.append((idx, val, False))
            i += 1
        return ''.join(buf), strings, variables


# ----------------------------------------------------------------------------------------------
def parse_args(code, open_idx):
    """code[open_idx] == '(' -> (argumen[list of str], idx_penutup). Berdasarkan keseimbangan."""
    depth = 0
    args, cur = [], []
    i = open_idx
    while i < len(code):
        c = code[i]
        if c in '([{':
            depth += 1
            if depth > 1:
                cur.append(c)
        elif c in ')]}':
            depth -= 1
            if depth == 0:
                a = ''.join(cur).strip()
                if a or args:
                    args.append(a)
                return args, i
            cur.append(c)
        elif c == ',' and depth == 1:
            args.append(''.join(cur).strip())
            cur = []
        else:
            if depth >= 1:
                cur.append(c)
        i += 1
    return args, len(code) - 1


def balanced(code, open_idx):
    """isi di dalam pasangan kurung yang dibuka di open_idx."""
    depth = 0
    for i in range(open_idx, len(code)):
        if code[i] in '([{':
            depth += 1
        elif code[i] in ')]}':
            depth -= 1
            if depth == 0:
                return code[open_idx + 1:i]
    return code[open_idx + 1:]


def split_params(sig):
    """'int $a, ?array $b = null' -> [(nama, ada_default)]"""
    params = []
    depth = 0
    cur = ''
    for c in sig + ',':
        if c in '([{':
            depth += 1
        elif c in ')]}':
            depth -= 1
        if c == ',' and depth == 0:
            p = cur.strip()
            cur = ''
            if p:
                m = re.search(r'\$(\w+)', p)
                params.append((m.group(1) if m else '?', '=' in p, p.startswith('...') or '...' in p.split('$')[0]))
        else:
            cur += c
    return params


class ClassInfo:
    def __init__(self, fqcn, short, src):
        self.fqcn, self.short, self.src = fqcn, short, src
        self.methods = {}        # nama -> dict
        self.props = {}          # nama -> fqcn tipe
        self.uses = {}           # alias -> fqcn
        self.namespace = ''


def build_classes(srcs):
    classes = {}
    for s in srcs:
        if not s.rel.startswith('app' + os.sep) or s.rel.endswith('autoload.php'):
            continue
        code = s.code
        ns = re.search(r'\bnamespace\s+([\w\\]+)\s*;', code)
        ns = ns.group(1) if ns else ''
        uses = {}
        for m in re.finditer(r'^\s*use\s+([\w\\]+)(?:\s+as\s+(\w+))?\s*;', code, re.M):
            fq = m.group(1).lstrip('\\')
            uses[m.group(2) or fq.split('\\')[-1]] = fq
        cm = re.search(r'\bclass\s+(\w+)', code)
        if not cm:
            continue
        short = cm.group(1)
        fqcn = (ns + '\\' if ns else '') + short
        ci = ClassInfo(fqcn, short, s)
        ci.namespace, ci.uses = ns, uses
        body_start = code.index('{', cm.end())
        # properti bertipe: private Foo $bar;
        for m in re.finditer(r'\b(?:private|protected|public)\s+(?:static\s+)?\??([\w\\]+)\s+\$(\w+)\s*(?:=|;)', code):
            t = m.group(1)
            if t.lower() in TYPE_KEYWORDS:
                continue
            ci.props[m.group(2)] = resolve_class(t, ci)
        for m in re.finditer(r'\b(?:(public|private|protected)\s+)?(static\s+)?function\s+(\w+)\s*\(', code):
            name = m.group(3)
            args, close = parse_args(code, m.end() - 1)
            params = split_params(','.join(args))
            tail = code[close + 1: close + 120]
            body_open = code.find('{', close)
            # cari penutup tubuh
            depth, k = 0, body_open
            while k < len(code):
                if code[k] == '{':
                    depth += 1
                elif code[k] == '}':
                    depth -= 1
                    if depth == 0:
                        break
                k += 1
            ci.methods[name] = {
                'vis': m.group(1) or 'public',
                'static': bool(m.group(2)),
                'params': params,
                'min': sum(1 for p in params if not p[1] and not p[2]),
                'max': 999 if any(p[2] for p in params) else len(params),
                'line': s.line_of(m.start()),
                'body': (body_open, k),
                'callers': [],
            }
        classes[fqcn] = ci
    return classes


def resolve_class(name, ci_or_ns, uses=None):
    """Pecahkan nama kelas relatif ke namespace / use."""
    if isinstance(ci_or_ns, ClassInfo):
        ns, uses = ci_or_ns.namespace, ci_or_ns.uses
    else:
        ns, uses = ci_or_ns, uses or {}
    if name.startswith('\\'):
        return name.lstrip('\\')
    first = name.split('\\')[0]
    if first in uses:
        return uses[first] + name[len(first):]
    return (ns + '\\' if ns else '') + name


# ----------------------------------------------------------------------------------------------
def run():
    paths = php_files(ROOT)
    srcs = [Src(p, ROOT) for p in paths]
    by_rel = {s.rel: s for s in srcs}
    problems = []   # (tingkat, berkas, baris, pesan)
    info = []

    def P(level, s, idx, msg):
        problems.append((level, s.rel, s.line_of(idx) if idx is not None else 0, msg))

    # ---- A. keseimbangan
    for s in srcs:
        for o, c in ('()', '[]', '{}'):
            if s.code.count(o) != s.code.count(c):
                P('ERROR', s, None, f"kurung {o}{c} tidak seimbang: {s.code.count(o)} vs {s.code.count(c)}")

    classes = build_classes(srcs)
    short_index = defaultdict(list)
    for fq, ci in classes.items():
        short_index[ci.short].append(fq)

    # ---- E. use & rujukan kelas
    for fq, ci in classes.items():
        for alias, target in ci.uses.items():
            if target.startswith('App\\') and target not in classes:
                P('ERROR', ci.src, None, f"use {target} tidak menuju kelas yang ada")
    def check_class_ref(s, idx, name, ns, uses, ctx):
        if name.lower() in TYPE_KEYWORDS:
            return
        fq = resolve_class(name, ns, uses)
        if fq in classes or fq in BUILTIN_CLASSES or fq.lstrip('\\') in BUILTIN_CLASSES:
            return
        if ns == '' and name in BUILTIN_CLASSES:
            return
        if name.startswith('\\') and name.lstrip('\\') in BUILTIN_CLASSES:
            return
        if '\\' not in fq and fq in BUILTIN_CLASSES:
            return
        P('ERROR', s, idx, f"kelas '{name}' ({ctx}) tidak terpecahkan -> {fq}")

    # ---- C/D. graf pemanggilan
    def class_of_file(s):
        for ci in classes.values():
            if ci.src is s:
                return ci
        return None

    called = defaultdict(list)       # (fq, metode) -> [(berkas, baris)]
    unresolved = defaultdict(list)   # metode -> [(berkas, baris, ekspresi)]

    def note_call(s, idx, fq, meth, args_n, is_static_call, caller_class):
        ci = classes.get(fq)
        loc = (s.rel, s.line_of(idx))
        if ci is None:
            return
        m = ci.methods.get(meth)
        if m is None:
            P('ERROR', s, idx, f"{ci.short}::{meth}() tidak ada")
            return
        called[(fq, meth)].append(loc)
        if is_static_call is True and not m['static'] and not (caller_class and caller_class.fqcn == fq):
            P('ERROR', s, idx, f"{ci.short}::{meth}() bukan static tetapi dipanggil statis")
        if is_static_call is False and m['static']:
            pass  # memanggil static lewat -> diizinkan PHP
        if m['vis'] == 'private' and not (caller_class and caller_class.fqcn == fq):
            P('ERROR', s, idx, f"{ci.short}::{meth}() private, dipanggil dari luar kelas")
        if args_n < m['min'] or args_n > m['max']:
            P('ERROR', s, idx, f"{ci.short}::{meth}() butuh {m['min']}..{m['max']} argumen, diberi {args_n}")

    for s in srcs:
        code = s.code
        cur = class_of_file(s)
        ns = cur.namespace if cur else ''
        uses = cur.uses if cur else {}
        # use di berkas non-kelas (process/pages)
        if not cur:
            for m in re.finditer(r'^\s*use\s+([\w\\]+)(?:\s+as\s+(\w+))?\s*;', code, re.M):
                fq = m.group(1).lstrip('\\')
                uses[m.group(2) or fq.split('\\')[-1]] = fq

        # variabel lokal -> kelas dari `$x = new Kelas(`
        var_types = {}
        for m in re.finditer(r'\$(\w+)\s*=\s*new\s+(\\?[\w\\]+)', code):
            var_types[m.group(1)] = resolve_class(m.group(2), ns, uses)

        # new X
        for m in re.finditer(r'\bnew\s+(\\?[A-Za-z_][\w\\]*)', code):
            check_class_ref(s, m.start(), m.group(1), ns, uses, 'new')
            fq = resolve_class(m.group(1), ns, uses)
            if fq in classes:
                ctor = classes[fq].methods.get('__construct')
                args, _ = parse_args(code, code.find('(', m.end())) if code[m.end():m.end() + 40].lstrip().startswith('(') else ([], 0)
                if ctor:
                    n_args = len([a for a in args if a != '']) if args else 0
                    if n_args < ctor['min'] or n_args > ctor['max']:
                        P('ERROR', s, m.start(), f"new {classes[fq].short}() butuh {ctor['min']}..{ctor['max']} argumen, diberi {n_args}")
                    called[(fq, '__construct')].append((s.rel, s.line_of(m.start())))
                elif args and any(a != '' for a in args):
                    P('ERROR', s, m.start(), f"new {classes[fq].short}() tidak punya konstruktor tetapi diberi argumen")
                else:
                    called[(fq, '__construct')].append((s.rel, s.line_of(m.start())))

        # (new X(...))->metode(
        for m in re.finditer(r'\(\s*new\s+(\\?[A-Za-z_][\w\\]*)\s*\(', code):
            args, close = parse_args(code, m.end() - 1)
            tail = re.match(r'\s*\)\s*->\s*(\w+)\s*\(', code[close + 1:])
            # pola: (new X(args))->m(  -> setelah ')' penutup new masih ada ')' penutup grup
            mm = re.match(r'\s*\)\s*->\s*(\w+)\s*\(', code[close + 1:])
            if mm:
                fq = resolve_class(m.group(1), ns, uses)
                call_open = close + 1 + mm.end() - 1
                cargs, _ = parse_args(code, call_open)
                note_call(s, m.start(), fq, mm.group(1), len([a for a in cargs if a != '']), False, cur)
                code_mark = (close + 1, mm.group(1))

        # X::metode(  (termasuk self/static/parent)
        for m in re.finditer(r'(?<![\w$>])(\\?[A-Za-z_][\w\\]*)\s*::\s*(\w+)\s*\(', code):
            cname = m.group(1)
            if cname.lower() in ('parent',):
                continue
            if cname == 'self' or cname == 'static':
                fq = cur.fqcn if cur else None
            else:
                fq = resolve_class(cname, ns, uses)
                check_class_ref(s, m.start(), cname, ns, uses, '::')
            args, _ = parse_args(code, m.end() - 1)
            if fq in classes:
                note_call(s, m.start(), fq, m.group(2), len([a for a in args if a != '']), True, cur)

        # $this->prop->metode(
        for m in re.finditer(r'\$this\s*->\s*(\w+)\s*->\s*(\w+)\s*\(', code):
            if cur and m.group(1) in cur.props:
                args, _ = parse_args(code, m.end() - 1)
                note_call(s, m.start(), cur.props[m.group(1)], m.group(2), len([a for a in args if a != '']), False, cur)
            else:
                unresolved[m.group(2)].append((s.rel, s.line_of(m.start()), f"$this->{m.group(1)}->{m.group(2)}"))

        # $this->metode(  (bukan properti-lalu-metode)
        for m in re.finditer(r'\$this\s*->\s*(\w+)\s*\((?!\s*\))?', code):
            pass
        for m in re.finditer(r'\$this\s*->\s*(\w+)\s*\(', code):
            # pastikan bukan bagian dari $this->prop->x( (regex sebelumnya menangani itu)
            if cur is None:
                continue
            args, _ = parse_args(code, m.end() - 1)
            note_call(s, m.start(), cur.fqcn, m.group(1), len([a for a in args if a != '']), False, cur)

        # $var->metode(  (var bukan $this)
        for m in re.finditer(r'\$(\w+)\s*->\s*(\w+)\s*\(', code):
            v = m.group(1)
            if v == 'this':
                continue
            args, _ = parse_args(code, m.end() - 1)
            if v in var_types and var_types[v] in classes:
                note_call(s, m.start(), var_types[v], m.group(2), len([a for a in args if a != '']), False, cur)
            else:
                unresolved[m.group(2)].append((s.rel, s.line_of(m.start()), f"${v}->{m.group(2)}"))

        # type hint / catch / instanceof
        for m in re.finditer(r'\bcatch\s*\(\s*([\w\\|]+)\s+\$\w+\s*\)', code):
            for part in m.group(1).split('|'):
                check_class_ref(s, m.start(), part, ns, uses, 'catch')
        for m in re.finditer(r'\binstanceof\s+(\\?[A-Za-z_][\w\\]*)', code):
            check_class_ref(s, m.start(), m.group(1), ns, uses, 'instanceof')
        for m in re.finditer(r'[(,]\s*\??(\\?[A-Za-z_][\w\\]*)\s+&?\.{0,3}\$\w+', code):
            nm = m.group(1)
            if nm.lower() in TYPE_KEYWORDS or nm.lower() in ('catch',):
                continue
            check_class_ref(s, m.start(), nm, ns, uses, 'type hint')
        for m in re.finditer(r'\)\s*:\s*\??(\\?[A-Za-z_][\w\\]*)\s*[{;]', code):
            nm = m.group(1)
            if nm.lower() in TYPE_KEYWORDS or nm.lower().startswith('end') or nm.lower() in ('else', 'default'):
                continue
            check_class_ref(s, m.start(), nm, ns, uses, 'return type')

    # ---- F. SQL placeholder
    for s in srcs:
        code = s.code
        # peta: posisi string -> teks
        smap = {idx: val for idx, val, kind in s.strings}
        for m in re.finditer(r'(\$\w+)\s*=\s*(?:\$this->)?\$?(?:pdo)\s*->\s*prepare\s*\(', code):
            var = m.group(1)
            args, close = parse_args(code, m.end() - 1)
            # rekonstruksi SQL dari string di dalam rentang prepare(...)
            sql = ''
            for idx, val, kind in s.strings:
                if m.end() - 1 <= idx <= close:
                    sql += val[1:-1] if len(val) >= 2 else val
            if not re.search(r'\b(SELECT|INSERT|UPDATE|DELETE)\b', sql, re.I):
                continue
            phs = re.findall(r'(?<![:\w]):(\w+)', sql)
            # abaikan :: dan ' :' di literal waktu (jam) -> sudah dibatasi lewat pola
            ph_set = set(phs)
            dup = {p for p in ph_set if phs.count(p) > 1}
            if dup:
                P('ERROR', s, m.start(), f"placeholder dipakai lebih dari sekali (HY093 bila emulate=false): {sorted(dup)}")
            # execute pertama setelah prepare pada variabel yang sama
            ex = re.compile(re.escape(var) + r'\s*->\s*execute\s*\(')
            nxt = ex.search(code, close)
            # batasi pada fungsi yang sama: sampai prepare berikutnya ke variabel yang sama
            again = re.compile(re.escape(var) + r'\s*=\s*(?:\$this->)?\$?pdo\s*->\s*prepare').search(code, close)
            if nxt and (not again or nxt.start() < again.start()):
                eargs, eclose = parse_args(code, nxt.end() - 1)
                keys = set()
                lit = ''.join(eargs)
                if eargs and eargs[0].startswith('['):
                    # kunci dari string di dalam array literal
                    for idx, val, kind in s.strings:
                        if nxt.end() - 1 <= idx <= eclose and re.fullmatch(r"'?:\w+'?|\":\w+\"", val):
                            keys.add(val.strip('\'"').lstrip(':'))
                    given = keys
                elif eargs and re.fullmatch(r'\$\w+', eargs[0]):
                    # array variabel: kumpulkan ':kunci' di dalam fungsi
                    param_var = eargs[0]
                    given = set()
                    seg_start = max(0, code.rfind('function', 0, m.start()))
                    for idx, val, kind in s.strings:
                        if seg_start <= idx <= eclose and re.fullmatch(r"':\w+'", val):
                            given.add(val.strip("'")[1:])
                    # hanya bila variabel itu memang array berisi kunci bernama
                else:
                    given = None
                if given is not None:
                    missing = ph_set - given
                    extra = given - ph_set
                    # kunci opsional yang ditambahkan dinamis ke SQL via interpolasi tidak ikut terhitung di ph_set
                    if missing:
                        P('ERROR', s, m.start(), f"SQL butuh placeholder {sorted(missing)} yang tidak ada di execute()")
                    if extra and not (eargs and re.fullmatch(r'\$\w+', eargs[0])):
                        P('ERROR', s, m.start(), f"execute() punya kunci {sorted(extra)} yang tidak ada di SQL")

    # ---- G. variabel dibaca tetapi tidak pernah didefinisikan (per fungsi / per skrip)
    SUPER = {'this', 'GLOBALS', '_POST', '_GET', '_SESSION', '_SERVER', '_FILES', '_COOKIE', '_REQUEST', '_ENV', 'argv', 'argc'}
    for s in srcs:
        code = s.code
        # rentang fungsi (termasuk closure `function (`)
        spans = []
        for m in re.finditer(r'\bfunction\b\s*&?\s*(\w*)\s*\(', code):
            args, close = parse_args(code, m.end() - 1)
            uses_m = re.match(r'\s*use\s*\(([^)]*)\)', code[close + 1:])
            bo = code.find('{', close)
            semi = code.find(';', close)
            if bo == -1 or (semi != -1 and semi < bo):
                continue
            depth, k = 0, bo
            while k < len(code):
                if code[k] == '{':
                    depth += 1
                elif code[k] == '}':
                    depth -= 1
                    if depth == 0:
                        break
                k += 1
            params = {p[0] for p in split_params(','.join(args))}
            usev = set(re.findall(r'\$(\w+)', uses_m.group(1))) if uses_m else set()
            spans.append((m.start(), bo, k, params | usev, m.group(1)))
        # fn() => arrow function: ikut lingkup induk (cukup toleran)
        def scope_of(pos):
            best = None
            for sp in spans:
                if sp[0] <= pos <= sp[2]:
                    if best is None or sp[0] > best[0]:
                        best = sp
            return best

        by_scope = defaultdict(list)
        for idx, val, in_str in s.vars:
            name = val.lstrip('$')
            if name in SUPER:
                continue
            pre = code[max(0, idx - 80):idx]
            stmt = re.split(r'[;{}]', pre)[-1]
            if re.search(r'\b(private|protected|public|static|var)\b', stmt) and 'function' not in stmt:
                continue  # deklarasi properti kelas
            sp = scope_of(idx)
            by_scope[sp[0] if sp else -1].append((idx, name))

        def assigned_names(region_code, params):
            a = set(params)
            for m in re.finditer(r'\$(\w+)\s*(?:\[[^\]]*\]\s*)*(?:=(?!=)|\.=|\+=|-=|\*=|/=|\?\?=|\+\+|--)', region_code):
                a.add(m.group(1))
            for m in re.finditer(r'\bforeach\s*\(', region_code):
                inner = balanced(region_code, m.end() - 1)
                am = re.search(r'\bas\s+(.*)$', inner, re.S)
                if am:
                    a |= set(re.findall(r'\$(\w+)', am.group(1)))
            for m in re.finditer(r'\bcatch\s*\([^)]*?\$(\w+)\s*\)', region_code):
                a.add(m.group(1))
            for m in re.finditer(r'\b(?:global|static)\s+([^;]+);', region_code):
                a |= set(re.findall(r'\$(\w+)', m.group(1)))
            for m in re.finditer(r'\[([^\]=]*)\]\s*=(?!=)', region_code):
                a |= set(re.findall(r'\$(\w+)', m.group(1)))
            for m in re.finditer(r'\blist\s*\(([^)]*)\)\s*=', region_code):
                a |= set(re.findall(r'\$(\w+)', m.group(1)))
            for m in re.finditer(r'&\s*\$(\w+)', region_code):
                a.add(m.group(1))
            for m in re.finditer(r'\bfn\s*\(([^)]*)\)', region_code):
                a |= set(re.findall(r'\$(\w+)', m.group(1)))
            # parameter fungsi bersarang & pola preg_match(..., $m)
            for m in re.finditer(r'\b(?:preg_match(?:_all)?|sscanf|parse_str|array_walk)\s*\(', region_code):
                args, _ = parse_args(region_code, m.end() - 1)
                for a_ in args[2:3]:
                    a |= set(re.findall(r'\$(\w+)', a_))
            return a

        for key, items in by_scope.items():
            if key == -1:
                # skrip tingkat atas: abaikan isi fungsi
                region = code
                for sp in spans:
                    region = region[:sp[0]] + ' ' * (sp[2] - sp[0] + 1) + region[sp[2] + 1:]
                defined = assigned_names(region, {'pdo'})  # $pdo datang dari config/koneksi.php
                # variabel dari include/require (header.php, dsb.) tak diketahui -> hanya lapor di berkas app/ dan process/
                if not (s.rel.startswith('app' + os.sep) or s.rel.startswith('process' + os.sep)):
                    continue
            else:
                sp = next(x for x in spans if x[0] == key)
                region = code[sp[0]:sp[2] + 1]
                defined = assigned_names(region, sp[3])
                # parameter fungsi bersarang di dalam region
            seen = set()
            for idx, name in items:
                if name not in defined and name not in seen:
                    seen.add(name)
                    P('WARN', s, idx, f"variabel ${name} dibaca tetapi tidak pernah didefinisikan dalam lingkupnya")

    # ---- H. metode menganggur
    unused = []
    for fq, ci in classes.items():
        for name, m in ci.methods.items():
            if name == '__construct':
                continue
            n = len(called.get((fq, name), []))
            amb = unresolved.get(name, [])
            m['callers'] = called.get((fq, name), [])
            if n == 0:
                unused.append((ci.short, name, m['vis'], m['line'], ci.src.rel, [f"{a}:{b}" for a, b, c in amb]))

    return srcs, classes, called, unresolved, problems, unused


if __name__ == '__main__':
    srcs, classes, called, unresolved, problems, unused = run()
    mode = sys.argv[2] if len(sys.argv) > 2 else 'all'
    print(f"Berkas PHP dipindai: {len(srcs)}  | kelas app: {len(classes)}  | metode: {sum(len(c.methods) for c in classes.values())}")
    errs = [p for p in problems if p[0] == 'ERROR']
    warns = [p for p in problems if p[0] == 'WARN']
    print(f"\n== ERROR: {len(errs)}")
    for p in errs:
        print(f"  {p[1]}:{p[2]}  {p[3]}")
    print(f"\n== WARN (heuristik variabel): {len(warns)}")
    for p in warns:
        print(f"  {p[1]}:{p[2]}  {p[3]}")
    print(f"\n== METODE TIDAK DIPANGGIL SIAPA PUN: {len(unused)}")
    for c, m, vis, line, rel, amb in unused:
        print(f"  {c}::{m}  ({vis}, {rel}:{line})" + (f"   [nama sama dipanggil via receiver tak terpecahkan: {', '.join(amb[:3])}]" if amb else ''))
    if mode == 'graph':
        print("\n== GRAF PEMANGGILAN")
        for fq, ci in sorted(classes.items()):
            print(f"\n{ci.short}")
            for name, m in ci.methods.items():
                cl = called.get((fq, name), [])
                ext = sorted({f"{a}" for a, b in cl if not a.endswith(ci.src.rel)})
                inn = len([1 for a, b in cl if a.endswith(ci.src.rel)])
                print(f"  {m['vis'][:3]} {'S ' if m['static'] else '  '}{name:34s} luar={len(ext)} dalam={inn}  {', '.join(ext[:4])}")
