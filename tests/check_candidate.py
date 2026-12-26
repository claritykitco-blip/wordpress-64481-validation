"""Verify the exact public candidate and parity with its isolated test helper."""
from pathlib import Path
import subprocess
import sys
root = Path(__file__).resolve().parents[1]
repo = Path(sys.argv[1]).resolve()
expected = "5ef08edd69fa5a743073c01391fd1fe49b0ed997"
actual = subprocess.check_output(["git", "-C", str(repo), "rev-parse", "HEAD"], text=True).strip()
assert actual == expected, (actual, expected)
policy = (root / "prototype/defensive-policy.php").read_text()
marker = "/**\n * Extracts a comparable HTTP(S) origin."
body = marker + policy.split(marker, 1)[1]
rest = (repo / "src/wp-includes/rest-api.php").read_text()
assert rest.count(body) == 1, "The tested helper differs from the pinned candidate."
assert (repo / "tests/phpunit/tests/rest-api/fetch-metadata.php").read_bytes() == (root / "tests/wp-tests-fetch-metadata.php").read_bytes(), "WordPress test mismatch."
subprocess.run(["git", "-C", str(repo), "apply", "--reverse", "--check", str(root / "wordpress-64481.patch")], check=True)
print("PASS: public candidate SHA, PHP policy/test parity and reverse patch applicability verified.")
