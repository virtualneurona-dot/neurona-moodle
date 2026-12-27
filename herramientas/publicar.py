#!/usr/bin/env python3
"""Empaqueta los plugins con version nueva y los publica en un canal.

  python3 herramientas/publicar.py prueba     empaqueta lo nuevo y lo pone en el canal de prueba
  python3 herramientas/publicar.py aprobar    pasa a "estable" (clientes) lo que esta en prueba
"""
import datetime, hashlib, io, json, pathlib, re, sys, zipfile

ROOT = pathlib.Path(__file__).resolve().parent.parent
PLUGINS = ROOT / 'plugins'
PACKAGES = ROOT / 'paquetes'
CHANNELS = ROOT / 'canales'


def read_channel(name):
    path = CHANNELS / f'{name}.json'
    return json.loads(path.read_text('utf-8')) if path.exists() else {'actualizado': '', 'plugins': {}}


def write_channel(name, data):
    data['actualizado'] = datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    (CHANNELS / f'{name}.json').write_text(json.dumps(data, indent=2, ensure_ascii=False) + '\n', 'utf-8')


def info(folder):
    text = (folder / 'version.php').read_text('utf-8')

    def get(pattern, required=True):
        m = re.search(pattern, text)
        if not m and required:
            sys.exit(f'{folder.name}: falta un dato en version.php ({pattern})')
        return m.group(1) if m else ''
    component = get(r"\$plugin->component\s*=\s*'([a-z]+_[a-z0-9_]+)'")
    if component != folder.name:
        sys.exit(f'{folder.name}: la carpeta debe llamarse {component}')
    deps = dict(re.findall(r"'([a-z]+_[a-z0-9_]+)'\s*=>\s*(\d+)", get(r'\$plugin->dependencies\s*=\s*\[(.*?)\]', False)))
    return {'component': component, 'version': int(get(r'\$plugin->version\s*=\s*(\d+)')),
            'release': get(r"\$plugin->release\s*=\s*'([^']+)'"), 'requiere': int(get(r'\$plugin->requires\s*=\s*(\d+)')),
            'dependencias': {k: int(v) for k, v in deps.items()}}


def package(folder, name):
    """ZIP reproducible: el mismo contenido siempre da el mismo archivo."""
    out = io.BytesIO()
    with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
        for f in sorted(p for p in folder.rglob('*') if p.is_file() and not any(x.startswith('.') for x in p.relative_to(folder).parts)):
            item = zipfile.ZipInfo(f'{name}/{f.relative_to(folder).as_posix()}', (2020, 1, 1, 0, 0, 0))
            item.external_attr = 0o644 << 16
            item.compress_type = zipfile.ZIP_DEFLATED
            z.writestr(item, f.read_bytes())
    return out.getvalue()


def content_hash(data):
    h = hashlib.sha256()
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        for n in sorted(z.namelist()):
            h.update(n.encode() + b'\0' + hashlib.sha256(z.read(n)).digest())
    return h.hexdigest()


def publish():
    channel, changed = read_channel('prueba'), []
    for folder in sorted(p for p in PLUGINS.iterdir() if p.is_dir()):
        i = info(folder)
        component = i.pop('component')
        data = package(folder, component.split('_', 1)[1])
        current = channel['plugins'].get(component)
        if current:
            same = content_hash((ROOT / current['archivo']).read_bytes()) == content_hash(data)
            if same:
                continue
            if i['version'] <= current['version']:
                sys.exit(f"{component}: hay cambios, pero la version sigue en {i['version']}. Sube $plugin->version en version.php.")
        path = PACKAGES / f"{component}-{i['version']}.zip"
        path.write_bytes(data)
        channel['plugins'][component] = {**i, 'archivo': path.relative_to(ROOT).as_posix(), 'sha256': hashlib.sha256(data).hexdigest()}
        changed.append(f"{component} {i['release']}")
    if changed:
        write_channel('prueba', channel)
    print('Publicado en prueba: ' + ', '.join(changed) if changed else 'Sin cambios.')


def approve():
    test, stable = read_channel('prueba'), read_channel('estable')
    changed = [f"{c} {p['release']}" for c, p in test['plugins'].items() if stable['plugins'].get(c) != p]
    if changed:
        stable['plugins'] = test['plugins']
        write_channel('estable', stable)
    print('Aprobado para clientes: ' + ', '.join(changed) if changed else 'Los clientes ya tienen lo ultimo.')


if __name__ == '__main__':
    actions = {'prueba': publish, 'aprobar': approve}
    if len(sys.argv) != 2 or sys.argv[1] not in actions:
        sys.exit(__doc__)
    actions[sys.argv[1]]()
