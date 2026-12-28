"""Regression coverage for the narrowly scoped, fail-closed audit exception."""
import unittest
from datetime import date

from audit_dependencies import EXCEPTION_EXPIRES, audit_findings


TODAY = date(2026, 12, 28)


def finding(advisory="CVE-2026-137940", fixes=None, aliases=None):
    return {"id": advisory, "fix_versions": fixes or [], "aliases": aliases or []}


def report(vulns=None, version="13.0.0", extra=None):
    return {"dependencies": [
        {"name": "fastf1", "version": "3.9.0", "vulns": []},
        {"name": "pillow", "version": version, "vulns": vulns or []},
        *(extra or []),
    ], "fixes": []}


class TestDependencyAudit(unittest.TestCase):
    def test_only_exact_unfixed_advisory_is_temporarily_accepted(self):
        for vulnerability in (finding(), finding("GHSA-rr9w-vmjp-9cg9"),
                              finding("PYSEC-known", aliases=["CVE-2026-137940"])):
            blocked, accepted = audit_findings(report([vulnerability]), 1, TODAY)
            self.assertEqual(blocked, [])
            self.assertEqual(len(accepted), 1)

    def test_new_vulnerability_still_blocks_even_with_existing_one(self):
        blocked, accepted = audit_findings(report([finding(), finding("CVE-other")]), 1, TODAY)
        self.assertEqual(len(blocked), 1)
        self.assertEqual(len(accepted), 1)

    def test_exception_never_applies_to_another_version_or_package(self):
        self.assertEqual(len(audit_findings(report([finding()], version="12.2.0"), 1, TODAY)[0]), 1)
        extra = [{"name": "other", "version": "13.0.0", "vulns": [finding()]}]
        self.assertEqual(len(audit_findings(report(extra=extra), 1, TODAY)[0]), 1)

    def test_available_fix_and_expiration_block(self):
        self.assertEqual(len(audit_findings(report([finding(fixes=["13.1.0"])]), 1, TODAY)[0]), 1)
        self.assertEqual(len(audit_findings(report([finding()]), 1, EXCEPTION_EXPIRES)[0]), 1)

    def test_clean_audit_passes_even_after_expiration(self):
        self.assertEqual(audit_findings(report(version="13.1.0"), 0, EXCEPTION_EXPIRES), ([], []))

    def test_audit_failure_missing_dependencies_and_inconsistent_status_block(self):
        invalid = [
            ({}, 1),
            ({"dependencies": []}, 0),
            ({"dependencies": [{"name": "fastf1", "version": "3.9.0", "vulns": []}]}, 0),
            (report(extra=[{"name": "other", "skip_reason": "not audited"}]), 0),
            (report(), 1),
            (report([finding()]), 0),
            (report([{"id": "CVE-2026-137940"}]), 1),
            (report([finding()]), 2),
        ]
        for data, code in invalid:
            with self.subTest(data=data, code=code), self.assertRaises(ValueError):
                audit_findings(data, code, TODAY)


if __name__ == "__main__":
    unittest.main()
