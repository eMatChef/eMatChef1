#!/usr/bin/env python3
"""Erzeugt .arch-index/ mit den Beziehungen, die Graphify nicht erkennt.

Frontend-API-Aufruf -> REST-Route -> Symfony-Controller, Importeure der
API-Funktionen sowie Doctrine-Entity -> Tabelle/Assoziationen.
Quellen: debug:router (JSON), Doctrine-Metadaten, frontend/src.
Voraussetzung: laufender Backend-Container (docker compose).

Konfidenz: EXTRACTED = deterministisch abgeleitet, AMBIGUOUS = mehrere
Deutungen möglich (Kandidat angegeben), UNRESOLVED = nicht ableitbar.
"""
import collections
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = ROOT / "frontend" / "src"
OUT = ROOT / ".arch-index"
CONSOLE = ["docker", "compose", "exec", "-T", "backend", "php"]
PH = "\0"  # Platzhalter für einen dynamischen Ausdruck in einer URL

DOCTRINE_PHP = r"""<?php
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$k = new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$k->boot();
$out = [];
foreach ($k->getContainer()->get('doctrine')->getManager()->getMetadataFactory()->getAllMetadata() as $m) {
    $assoc = [];
    foreach ($m->getAssociationMappings() as $f => $a) {
        $a = (array) $a;
        $assoc[] = ['field' => $f, 'type' => $a['type'], 'target' => $a['targetEntity'],
            'mappedBy' => $a['mappedBy'] ?? null, 'inversedBy' => $a['inversedBy'] ?? null,
            'joinColumns' => array_map(fn ($j) => ((array) $j)['name'], $a['joinColumns'] ?? [])];
    }
    $out[] = ['entity' => $m->getName(), 'table' => $m->getTableName(), 'associations' => $assoc];
}
echo json_encode($out);
"""
ASSOC_TYPES = {1: "OneToOne", 2: "ManyToOne", 4: "OneToMany", 8: "ManyToMany"}


def run(args, stdin=None):
    return subprocess.run(args, cwd=ROOT, input=stdin, capture_output=True, text=True, check=True).stdout


def read_literal(s, i):
    """Liest ein String-/Template-Literal ab s[i]; liefert (Teile, Endindex).

    Teile sind Strings oder ('expr', Ausdruck) für ${...}."""
    q, i, parts, buf = s[i], i + 1, [], ""
    while i < len(s):
        c = s[i]
        if c == "\\":
            buf += s[i + 1]
            i += 2
        elif c == q:
            return parts + [buf], i + 1
        elif q == "`" and s.startswith("${", i):
            depth, j = 1, i + 2
            while depth:
                depth += {"{": 1, "}": -1}.get(s[j], 0)
                j += 1
            parts += [buf, ("expr", s[i + 2:j - 1].strip())]
            buf, i = "", j
        else:
            buf += c
            i += 1
    raise ValueError("unterminated literal")


def literal_after(s, i):
    """Literal am ersten Nicht-Leerzeichen ab i, sonst None."""
    m = re.compile(r"\s*").match(s, i)
    j = m.end()
    return read_literal(s, j) if j < len(s) and s[j] in "'\"`" else None


HELPER = re.compile(
    r"(?:const|let)\s+(\w+)\s*=\s*(?:\([^)]*\)\s*(?::\s*\w+\s*)?=>)?"
    r"|function\s+(\w+)\s*\([^)]*\)\s*(?::\s*\w+\s*)?\{\s*return\b")


def helpers_of(s):
    """URL-Hilfen der Datei: Name -> Literal-Teile (nur wenn es /api-URLs sind)."""
    found = {}
    for m in HELPER.finditer(s):
        lit = literal_after(s, m.end())
        if lit and "".join(p for p in lit[0] if isinstance(p, str)).lstrip("/").startswith("api/"):
            name = m.group(1) or m.group(2)
            found[name] = None if name in found else lit[0]  # doppelt definiert -> mehrdeutig
    return found


def normalize(parts, helpers, seen=()):
    """Literal-Teile -> (URL mit Platzhaltern, eindeutig?)."""
    url, sure = "", True
    for p in parts:
        if isinstance(p, str):
            url += p
            continue
        name = re.match(r"(\w+)\s*(\(|$)", p[1])
        if name and name.group(1) in helpers and name.group(1) not in seen:
            sub = helpers[name.group(1)]
            if sub is None:
                return None, False
            u, ok = normalize(sub, helpers, seen + (name.group(1),))
            if u is None:
                return None, False
            url, sure = url + u, sure and ok
        else:
            url += PH
    return url, sure


def load_routes():
    routes = []
    for name, r in json.loads(run(CONSOLE + ["bin/console", "debug:router", "--format=json"])).items():
        req = r.get("requirements")
        routes.append({
            "name": name,
            "path": r["path"],
            "methods": None if r["method"] == "ANY" else set(r["method"].split("|")),
            "controller": r.get("defaults", {}).get("_controller", ""),
            "req": req if isinstance(req, dict) else {},
        })
    return routes


def segment_match(route_seg, seg, req):
    """(passt?, Unsicherheit) – 0 sicher, 1 Parameter mit Requirement, 2 Laufzeitwert trifft festes Segment."""
    params = re.findall(r"\{(\w+)\}", route_seg)
    if PH in seg:
        if not params:
            # dynamischer Wert könnte genau dieses feste Segment (bzw. dessen Rest) sein
            return re.fullmatch(".*".join(map(re.escape, seg.split(PH))), route_seg) is not None, 2
        if route_seg == "{%s}" % params[0] and seg == PH:
            return True, int(params[0] in req)
        frame = re.escape(route_seg)
        for p in params:
            frame = frame.replace(re.escape("{%s}" % p), ".*")
        return re.fullmatch(frame, seg.replace(PH, "")) is not None, 2
    if not params:
        return route_seg == seg, 0
    rx = re.escape(route_seg)
    for p in params:
        rx = rx.replace(re.escape("{%s}" % p), "(?:%s)" % req.get(p, "[^/]+"))
    return re.fullmatch(rx, seg) is not None, 0


def match_route(url, method, routes):
    """Symfony-Semantik: erste passende Route gewinnt. -> (Route|None, Konfidenz, Kandidaten)."""
    segs = url.split("?")[0].rstrip("/").split("/")
    glued = any(PH in s and s != PH for s in segs)
    hits = []
    for r in routes:
        if r["methods"] and method not in r["methods"]:
            continue
        rsegs = r["path"].rstrip("/").split("/")
        if len(rsegs) != len(segs):
            continue
        res = [segment_match(a, b, r["req"]) for a, b in zip(rsegs, segs)]
        if all(ok for ok, _ in res):
            hits.append((r, max(u for _, u in res)))
    if not hits:
        return None, "UNRESOLVED", []
    # Routen nach dem ersten sicheren Treffer erreicht Symfony nie; davor kann der Laufzeitwert umlenken
    strict = next((i for i, (_, u) in enumerate(hits) if not u), None)
    reachable = hits if strict is None else hits[:strict + 1]
    primary = min(reachable, key=lambda h: h[1])[0]  # Parameter-Route vor zufälligem Literal-Treffer
    cands = [h["controller"] for h, _ in reachable]
    sure = not glued and len(set(cands)) == 1
    return primary, "EXTRACTED" if sure else "AMBIGUOUS", cands


CALL = re.compile(r"\bapiClient\s*\.\s*(get|post|put|patch|delete)\s*(?=[<(])")


def args_start(s, i):
    """Index nach der öffnenden Klammer; überspringt beliebig tief geschachtelte Typargumente."""
    if s[i] == "<":
        depth = 0
        while True:
            c = s[i]
            if c == "<":
                depth += 1
            elif c == ">" and s[i - 1] != "=":
                depth -= 1
                if not depth:
                    break
            i += 1
        i = re.compile(r"\s*").match(s, i + 1).end()
    return i + 1 if s[i] == "(" else None
FUNC = re.compile(r"(?:export\s+)?(?:async\s+)?function\s+(\w+)|(?:export\s+)?const\s+(\w+)\s*=\s*(?:async\s*)?\(")
IMPORT = re.compile(r"import\s+(?:type\s+)?\{([^}]*)\}\s*from\s*['\"]([^'\"]+)['\"]")


def frontend_files():
    for f in sorted(SRC.rglob("*")):
        if f.suffix in (".ts", ".vue") and ".spec." not in f.name and "_archive" not in f.parts:
            yield f


def resolve_import(src_file, spec):
    if spec.startswith("@/"):
        base = SRC / spec[2:]
    elif spec.startswith("."):
        base = (src_file.parent / spec).resolve()
    else:
        return None
    for c in (base, pathlib.Path(f"{base}.ts"), base / "index.ts"):
        if c.is_file():
            return c
    return None


def scan_frontend(routes):
    exported = collections.defaultdict(list)  # global eindeutige Helfer (z. B. printLayoutTemplateUrl)
    texts = {f: f.read_text(encoding="utf-8", errors="ignore") for f in frontend_files()}
    local = {f: helpers_of(s) for f, s in texts.items()}
    for f, hs in local.items():
        for n, v in hs.items():
            if re.search(r"export\s+(?:const|function)\s+%s\b" % n, texts[f]):
                exported[n].append(v)
    calls, consumers = [], []
    for f, s in texts.items():
        rel = f.relative_to(ROOT).as_posix()
        helpers = {n: v[0] for n, v in exported.items() if len(v) == 1} | local[f]
        funcs = [(m.start(), m.group(1) or m.group(2)) for m in FUNC.finditer(s)]
        for m in CALL.finditer(s):
            line = s.count("\n", 0, m.start()) + 1
            fn = next((n for pos, n in reversed(funcs) if pos < m.start()), "")
            method = m.group(1).upper()
            start = args_start(s, m.end())
            if start is None:
                continue
            lit = literal_after(s, start)
            if lit:
                parts, end = lit
                if re.match(r"\s*\+", s[end:]):
                    parts = parts + [("expr", "concat")]
            else:
                arg = re.match(r"\s*([\w.]+(?:\([^()]*\))?)", s[start:])
                parts = [("expr", arg.group(1))] if arg else [("expr", "?")]
                # lokale Variable: nur wenn alle Literale ihrer Zuweisung denselben Pfad ergeben
                fn_start = next((pos for pos, _ in reversed(funcs) if pos < m.start()), 0)
                var = arg and re.search(r"const\s+%s\s*=([^\n]*)" % re.escape(arg.group(1)), s[fn_start:m.start()])
                if var:
                    lits, k, txt = [], 0, var.group(1)
                    while q := re.search(r"['\"`]", txt[k:]):
                        lit, k = read_literal(txt, k + q.start())
                        lits.append(lit)
                    paths = {(normalize(lit, local[f])[0] or "").split("?")[0] for lit in lits}
                    if lits and len(paths) == 1:
                        parts = lits[0]
            url, sure = normalize(parts, helpers)
            if url is None or not url.lstrip("/").startswith("api/") and not url.startswith(PH + "/api"):
                expr = "".join(p if isinstance(p, str) else "${%s}" % p[1] for p in parts)
                calls.append(("UNRESOLVED", method, "", "", fn, f"{rel}:{line}", expr, ""))
                continue
            url = "/" + url.lstrip("/")
            route, conf, cands = match_route(url, method, routes)
            if not sure and conf == "EXTRACTED":
                conf = "AMBIGUOUS"
            shown = url.replace(PH, "{*}")
            others = ",".join(sorted(set(cands) - {route["controller"]})) if route else ""
            calls.append((conf, method, route["path"] if route else "", route["controller"] if route else "",
                          fn, f"{rel}:{line}", shown, others))
        for m in IMPORT.finditer(s):
            target = resolve_import(f, m.group(2))
            if target and target.is_relative_to(SRC / "api"):
                for name in re.split(r"\s*,\s*", m.group(1).strip()):
                    name = re.sub(r"^type\s+|\s+as\s+\w+$", "", name).strip()
                    if name:
                        consumers.append((target.relative_to(ROOT).as_posix(), name, rel))
    return calls, consumers


def write(name, header, rows):
    with open(OUT / name, "w", encoding="utf-8") as fh:
        fh.write("\t".join(header) + "\n")
        for r in sorted(rows):
            fh.write("\t".join(str(c) for c in r) + "\n")


def main():
    OUT.mkdir(exist_ok=True)
    routes = load_routes()
    calls, consumers = scan_frontend(routes)
    entities = json.loads(run(CONSOLE, stdin=DOCTRINE_PHP))

    write("routes.tsv", ["method", "path", "controller", "route_name"],
          [("|".join(sorted(r["methods"])) if r["methods"] else "ANY", r["path"], r["controller"], r["name"])
           for r in routes])
    write("endpoints.tsv", ["confidence", "method", "route_path", "controller", "frontend_function",
                            "call_site", "frontend_url", "other_candidates"], calls)
    write("api-consumers.tsv", ["api_module", "imported_name", "consumer_file"], set(consumers))
    write("entities.tsv", ["entity", "table"], [(e["entity"], e["table"]) for e in entities])
    write("associations.tsv", ["entity", "field", "type", "target", "mapped_by", "inversed_by", "join_columns"],
          [(e["entity"], a["field"], ASSOC_TYPES.get(a["type"], a["type"]), a["target"], a["mappedBy"] or "",
            a["inversedBy"] or "", ",".join(a["joinColumns"])) for e in entities for a in e["associations"]])

    stats = collections.Counter(c[0] for c in calls)
    print(f"routes={len(routes)} calls={len(calls)} {dict(stats)} consumers={len(set(consumers))} "
          f"entities={len(entities)} -> {OUT.relative_to(ROOT)}/")


if __name__ == "__main__":
    sys.exit(main())
