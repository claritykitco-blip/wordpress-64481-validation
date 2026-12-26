"""Verify the exact public candidate and parity with its isolated test helper."""
from pathlib import Path
import subprocess
import sys
root = Path(__file__).resolve().parents[1]
repo = Path(sys.argv[1]).resolve()
expected = "895996492c963a03c9d765edcff27426d6a6fcc5"
actual = subprocess.check_output(["git", "-C", str(repo), "rev-parse", "HEAD"], text=True).strip()
assert actual == expected, (actual, expected)
policy = (root / "prototype/defensive-policy.php").read_text()
marker = "/**\n * Extracts a comparable HTTP(S) origin."
body = marker + policy.split(marker, 1)[1]
rest = (repo / "src/wp-includes/rest-api.php").read_text()
assert rest.count(body) == 1, "The tested helper differs from the pinned candidate."
assert (repo / "tests/phpunit/tests/rest-api/fetch-metadata.php").read_bytes() == (root / "tests/wp-tests-fetch-metadata.php").read_bytes(), "WordPress test mismatch."
print("PASS: public candidate SHA and PHP policy/test parity verified.")
