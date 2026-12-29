#!/usr/bin/env python3
"""Uploads a demo website to drawlead.com/insights, for Claude or a person to run.

    python3 _dev/tools/upload-demo.py site.zip --title "Organic Store" --summary "One line about it"
    python3 _dev/tools/upload-demo.py site-folder/ --title "…" --summary "…" --publish
    python3 _dev/tools/upload-demo.py new.zip --replace 12      (new files for insight 12)

Takes a .zip, a folder (zipped for you) or one .html file. Saves a draft unless
--publish is given; --replace on a live insight changes the live page at once.

The API key comes from Admin -> API keys. Save it once in the Mac's Keychain; it
asks for the key without showing it:

    security add-generic-password -U -s drawlead-insights-api -a api -w

or set DRAWLEAD_KEY. The key is never printed.
"""
import argparse, io, json, os, pathlib, subprocess, sys, urllib.error, urllib.request, uuid, zipfile

SKIP_DIRS = {'.git', 'node_modules', '__MACOSX'}


def find_key():
    key = os.environ.get('DRAWLEAD_KEY', '').strip()
    if not key and sys.platform == 'darwin':
        r = subprocess.run(['security', 'find-generic-password', '-s', 'drawlead-insights-api', '-a', 'api', '-w'],
                           capture_output=True, text=True)
        key = r.stdout.strip()
    if not key:
        sys.exit('No API key found. Make one in Admin -> API keys, then save it with:\n'
                 '  security add-generic-password -U -s drawlead-insights-api -a api -w')
    return key


def send(method, url, data, headers):
    req = urllib.request.Request(url, data=data, method=method, headers={'User-Agent': 'demo-uploader', **headers})
    try:
        with urllib.request.urlopen(req, timeout=180) as r:
            return json.load(r)
    except urllib.error.HTTPError as e:
        try:
            msg = json.load(e)['error']['message']
        except Exception:
            msg = 'The server answered %d.' % e.code
        sys.exit('Failed: ' + msg)
    except urllib.error.URLError as e:
        sys.exit('Could not reach the site: %s' % e.reason)


def read_page(path):
    if path.is_dir():
        buf = io.BytesIO()
        with zipfile.ZipFile(buf, 'w', zipfile.ZIP_DEFLATED) as z:
            for f in sorted(path.rglob('*')):
                rel = f.relative_to(path)
                if f.is_file() and not f.is_symlink() and not any(p in SKIP_DIRS or p.startswith('.') for p in rel.parts):
                    z.write(f, rel.as_posix())
        return path.resolve().name + '.zip', 'application/zip', buf.getvalue()
    types = {'.zip': 'application/zip', '.html': 'text/html'}
    if not path.is_file() or path.suffix.lower() not in types:
        sys.exit('Give a .zip file, an .html file or a folder.')
    return path.name, types[path.suffix.lower()], path.read_bytes()


def main():
    p = argparse.ArgumentParser(description='Upload a demo website to Drawlead Insights.')
    p.add_argument('page', type=pathlib.Path, help='.zip, .html or a folder')
    p.add_argument('--title')
    p.add_argument('--summary')
    p.add_argument('--slug')
    p.add_argument('--category')
    p.add_argument('--body', type=pathlib.Path, help='an .html file with the short text')
    p.add_argument('--publish', action='store_true')
    p.add_argument('--replace', type=int, metavar='ID', help='change this insight instead of making a new one')
    p.add_argument('--site', default='https://drawlead.com', help=argparse.SUPPRESS)
    a = p.parse_args()
    if not a.replace and not a.title:
        p.error('--title is needed for a new demo')
    if a.publish and not a.replace and not a.summary:
        p.error('--summary is needed to publish')

    api = a.site.rstrip('/') + '/api/v1'
    name, ctype, data = read_page(a.page)
    auth = {'Authorization': 'Bearer ' + find_key()}

    def call(method, path, body=None):
        h = dict(auth, **{'Content-Type': 'application/json'})
        if method == 'POST':
            h['Idempotency-Key'] = uuid.uuid4().hex
        return send(method, api + path, json.dumps(body or {}).encode(), h)

    up = call('POST', '/uploads', {'filename': name, 'content_type': ctype, 'size': len(data)})
    send('PUT', up['upload_url'], data, {'Content-Type': ctype})
    fields = {k: getattr(a, k) for k in ('title', 'summary', 'slug', 'category') if getattr(a, k)}
    if a.body:
        fields['body_html'] = a.body.read_text(encoding='utf-8')
    fields['file_upload_id'] = up['upload_id']
    if a.replace:
        r = call('PATCH', '/insights/%d' % a.replace, fields)
    else:
        r = call('POST', '/insights', dict(fields, type='demo'))
    if a.publish and r['status'] != 'published':
        r = call('POST', '/insights/%d/publish' % r['id'])
    live = r['status'] == 'published'
    print(json.dumps({'id': r['id'], 'status': r['status'],
                      'insight_link': r['url'] if live else r['preview_url'],
                      'demo_link': r['demo_url'] if live else r['demo_preview_url']}, indent=2))


if __name__ == '__main__':
    main()
