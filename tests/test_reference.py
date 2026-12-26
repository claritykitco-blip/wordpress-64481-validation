"""Independent executable specification. Does not execute PHP."""
import ipaddress
import json
import re
from pathlib import Path
from urllib.parse import urlsplit

def origin(url, strict=False):
    if not isinstance(url, str) or not url or re.search(r'[\x00-\x20\x7f,\\]', url):
        return None
    if strict and not re.fullmatch(r'(?i)https?://(?:\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::[0-9]+)?', url):
        return None
    try:
        p = urlsplit(url)
        if p.scheme not in ('http', 'https') or not p.hostname or p.username is not None or p.password is not None:
            return None
        host = p.hostname.lower()
        if ':' in host:
            host = '[' + ipaddress.IPv6Address(host).packed.hex() + ']'
        elif not re.fullmatch(r'[a-z0-9.-]+', host):
            return None
        port = p.port if p.port is not None else (443 if p.scheme == 'https' else 80)
        if not 1 <= port <= 65535:
            return None
        return p.scheme, host, port
    except ValueError:
        return None

def decision(method, site, source, target):
    if method.upper() in ('GET', 'HEAD', 'OPTIONS'):
        return 'not_applicable'
    if site in ('cross-site', 'same-site'):
        return 'cross_site'
    if source is not None:
        a, b = origin(source, True), origin(target)
        if a is None or b is None:
            return 'origin_invalid'
        return 'same_origin' if a == b else 'origin_mismatch'
    return 'same_origin' if site == 'same-origin' else 'no_signal'

if __name__ == '__main__':
    cases = json.loads(Path(__file__).with_name('vectors.json').read_text())
    for i, (method, site, source, target, expected) in enumerate(cases, 1):
        actual = decision(method, site, source, target)
        assert actual == expected, (i, actual, expected)
    print(f'PASS: {len(cases)} vectors in independent Python specification (not PHP).')
