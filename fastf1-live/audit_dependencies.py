"""Fail closed on dependency audit errors; allow only one expiring advisory."""
import json
import os
import subprocess
import sys
from datetime import date, datetime, timezone
from pathlib import Path

# Pillow is transitive through FastF1 → matplotlib. The private bridge exposes
# numeric telemetry, schedules and JSON; it has no image-upload, image-processing
# or ImageMath endpoint. The upstream patch was not published on PyPI at review.
# Track remediation in https://github.com/ButtiGit/pitmetric/pull/160.
# Recheck by this UTC date; no automatic renewal.
EXCEPTION_EXPIRES = date(2027, 1, 15)
PILLOW_ADVISORY_IDS = {"CVE-2026-137940", "GHSA-rr9w-vmjp-9cg9"}


def audit_findings(report: dict, exit_code: int, today: date) -> tuple[list[str], list[str]]:
    """Validate an unfiltered pip-audit result and classify every finding."""
    if exit_code not in (0, 1):
        raise ValueError(f"Unexpected pip-audit exit code: {exit_code}")
    dependencies = report.get("dependencies") if isinstance(report, dict) else None
    if not isinstance(dependencies, list) or not dependencies:
        raise ValueError("Missing or empty dependency audit")
    seen = set()
    blocked = []
    accepted = []
    for dependency in dependencies:
        if not isinstance(dependency, dict) or "skip_reason" in dependency:
            raise ValueError("A dependency was not audited")
        name, version, vulns = (dependency.get(key) for key in ("name", "version", "vulns"))
        if not isinstance(name, str) or not name or not isinstance(version, str) or not version or not isinstance(vulns, list):
            raise ValueError("Malformed audited dependency")
        name = name.lower().replace("_", "-")
        if name in seen:
            raise ValueError("Duplicate audited dependency")
        seen.add(name)
        for finding in vulns:
            if not isinstance(finding, dict):
                raise ValueError("Malformed vulnerability")
            advisory = finding.get("id")
            fixes = finding.get("fix_versions")
            aliases = finding.get("aliases", [])
            if (not isinstance(advisory, str) or not advisory
                    or not isinstance(fixes, list) or not all(isinstance(item, str) for item in fixes)
                    or not isinstance(aliases, list) or not all(isinstance(item, str) for item in aliases)):
                raise ValueError("Incomplete vulnerability data")
            description = f"{name} {version}: {advisory}"
            if (name == "pillow" and version == "13.0.0"
                    and ({advisory, *aliases} & PILLOW_ADVISORY_IDS)
                    and not fixes and today < EXCEPTION_EXPIRES):
                accepted.append(description)
            else:
                blocked.append(description)
    if not {"fastf1", "pillow"}.issubset(seen):
        raise ValueError("Required FastF1/Pillow dependencies missing from audit")
    if (exit_code == 0) != (not blocked and not accepted):
        raise ValueError("Audit status does not match the vulnerability report")
    return blocked, accepted


def main(report_path: Path) -> int:
    report_path.unlink(missing_ok=True)
    audit = subprocess.run([
        sys.executable, "-m", "pip_audit", "--strict", "--format", "json",
        "--output", str(report_path),
        "-r", str(Path(__file__).with_name("requirements.txt")),
    ], check=False)
    try:
        report = json.loads(report_path.read_text(encoding="utf-8"))
        blocked, accepted = audit_findings(report, audit.returncode, datetime.now(timezone.utc).date())
    except (OSError, ValueError) as error:
        print(f"FastF1 audit could not be verified: {error}", file=sys.stderr)
        return 1

    for finding in blocked:
        print(f"Blocking vulnerability: {finding}", file=sys.stderr)
    for finding in accepted:
        print(f"Temporarily accepted: {finding}")
    if accepted:
        warning = (
            "Pillow 13.0.0 CVE-2026-137940 remains open in the private FastF1 bridge. "
            f"Temporary exception expires {EXCEPTION_EXPIRES.isoformat()} UTC, "
            "or immediately when a fix is reported. See PR #160 and the full audit artifact."
        )
        print(f"::warning::{warning}")
        if summary := os.getenv("GITHUB_STEP_SUMMARY"):
            with Path(summary).open("a", encoding="utf-8") as file:
                file.write(f"### FastF1 dependency audit\n\n⚠️ {warning}\n\n")
    elif not blocked:
        print("FastF1 dependency audit: no known vulnerabilities.")
    return int(bool(blocked))


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit("Usage: audit_dependencies.py REPORT_PATH")
    sys.exit(main(Path(sys.argv[1]).resolve()))
