#!/usr/bin/env python3
"""Git post-commit hook：依 commit 標題自動遞增版號、更新 CHANGELOG.md（及 VERSION / package.json），並併入同一次 commit。"""

from __future__ import annotations

import datetime
import os
import re
import subprocess
import sys
from pathlib import Path

SECTION_ORDER = [
    "### 新增 (Added)",
    "### 調整 (Changed)",
    "### 移除 (Removed)",
]

MAJOR_PREFIX_RE = re.compile(r"^(\[(重大|破壞|架構)\]|breaking\b|.*!:)", re.IGNORECASE)
MINOR_PREFIX_RE = re.compile(r"^(\[新增\]|feat\b|add\b)", re.IGNORECASE)
PATCH_PREFIX_RE = re.compile(
    r"^(\[(調整|修正|修改|更新|優化|重構|移除|刪除)\]|fix\b|update\b|refactor\b|remove\b|delete\b|chore\b|docs\b)",
    re.IGNORECASE,
)

MAJOR_KEYWORD_RE = re.compile(r"(重大|破壞|架構|breaking)", re.IGNORECASE)
MINOR_KEYWORD_RE = re.compile(r"(新增|\bfeat\b|\badd\b)", re.IGNORECASE)
REMOVE_KEYWORD_RE = re.compile(r"(移除|刪除|\bremove\b|\bdelete\b)", re.IGNORECASE)
CHANGE_KEYWORD_RE = re.compile(
    r"(調整|修正|修改|更新|優化|重構|\bfix\b|\bupdate\b|\brefactor\b|\bchore\b|\bdocs\b)",
    re.IGNORECASE,
)

VERSION_HEADER_RE = re.compile(r"^## \[v?(\d+)\.(\d+)\.(\d+)\]")
SEMVER_RE = re.compile(r"^v?(\d+)\.(\d+)\.(\d+)$")
UNRELEASED_HEADER_RE = re.compile(r"^## \[Unreleased\]\s*$")
PKG_VERSION_RE = re.compile(r'("version"\s*:\s*")[^"]*(")')


def run_git(
    args: list[str], cwd: Path, env: dict[str, str] | None = None
) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        ["git", *args],
        cwd=str(cwd),
        capture_output=True,
        text=True,
        encoding="utf-8",
        errors="replace",
        env=env,
        check=False,
    )


def get_repo_root() -> Path:
    res = subprocess.run(
        ["git", "rev-parse", "--show-toplevel"],
        capture_output=True,
        text=True,
        encoding="utf-8",
        check=True,
    )
    return Path(res.stdout.strip())


def get_git_dir(repo_root: Path) -> Path:
    res = run_git(["rev-parse", "--git-dir"], repo_root)
    p = Path(res.stdout.strip())
    return p if p.is_absolute() else (repo_root / p)


def is_merge_or_rebase(repo_root: Path) -> bool:
    git_dir = get_git_dir(repo_root)
    for marker in ("MERGE_HEAD", "REBASE_HEAD", "CHERRY_PICK_HEAD", "rebase-merge", "rebase-apply"):
        if (git_dir / marker).exists():
            return True
    parents = run_git(["log", "-1", "--pretty=%P"], repo_root).stdout.strip().split()
    return len(parents) > 1


def get_head_commit_message(repo_root: Path) -> tuple[str, str]:
    raw = run_git(["log", "-1", "--pretty=%B"], repo_root).stdout.lstrip("\ufeff")
    subject = ""
    for line in raw.splitlines():
        stripped = line.strip()
        if stripped:
            subject = stripped
            break
    return subject, raw


def find_manual_version_bump(repo_root: Path) -> str | None:
    """若本次 commit 的 CHANGELOG.md 已手動新增版本號標題（## [vX.Y.Z]），回傳該版號（X.Y.Z）。"""
    diff = run_git(["show", "--pretty=", "-U0", "HEAD", "--", "CHANGELOG.md"], repo_root).stdout
    for line in diff.splitlines():
        if line.startswith("+") and not line.startswith("+++"):
            m = VERSION_HEADER_RE.match(line[1:])
            if m:
                return f"{m.group(1)}.{m.group(2)}.{m.group(3)}"
    return None


def classify_commit(subject: str) -> tuple[str, str]:
    """回傳 (bump_level, section_title)，bump_level 為 major / minor / patch。"""
    if MAJOR_PREFIX_RE.search(subject):
        bump = "major"
    elif MINOR_PREFIX_RE.search(subject):
        bump = "minor"
    elif PATCH_PREFIX_RE.search(subject):
        bump = "patch"
    elif MAJOR_KEYWORD_RE.search(subject):
        bump = "major"
    elif REMOVE_KEYWORD_RE.search(subject) or CHANGE_KEYWORD_RE.search(subject):
        bump = "patch"
    elif MINOR_KEYWORD_RE.search(subject):
        bump = "minor"
    else:
        bump = "patch"

    if re.match(r"^\[(移除|刪除)\]", subject):
        section = "### 移除 (Removed)"
    elif re.match(r"^\[(調整|修正|修改|更新|優化|重構)\]", subject):
        section = "### 調整 (Changed)"
    elif re.match(r"^\[新增\]", subject):
        section = "### 新增 (Added)"
    elif REMOVE_KEYWORD_RE.search(subject):
        section = "### 移除 (Removed)"
    elif CHANGE_KEYWORD_RE.search(subject):
        section = "### 調整 (Changed)"
    elif MINOR_KEYWORD_RE.search(subject):
        section = "### 新增 (Added)"
    else:
        section = "### 調整 (Changed)"

    return bump, section


def bump_version(latest: tuple[int, int, int], level: str) -> tuple[str, str]:
    """回傳 (tag_version 如 v1.2.3, semver 如 1.2.3)。"""
    major, minor, patch = latest
    if level == "major":
        semver = f"{major + 1}.0.0"
    elif level == "minor":
        semver = f"{major}.{minor + 1}.0"
    else:
        semver = f"{major}.{minor}.{patch + 1}"
    return f"v{semver}", semver


def find_latest_version(lines: list[str], repo_root: Path) -> tuple[int, int, int]:
    changelog_ver = (0, 0, 0)
    for line in lines:
        m = VERSION_HEADER_RE.match(line)
        if m:
            changelog_ver = (int(m.group(1)), int(m.group(2)), int(m.group(3)))
            break

    version_file = repo_root / "VERSION"
    file_ver = (0, 0, 0)
    if version_file.is_file():
        raw = version_file.read_text(encoding="utf-8-sig", errors="replace").strip()
        m = SEMVER_RE.match(raw)
        if m:
            file_ver = (int(m.group(1)), int(m.group(2)), int(m.group(3)))

    return max(changelog_ver, file_ver)


def parse_unreleased_sections(unreleased_lines: list[str]) -> dict[str, list[str]]:
    sections: dict[str, list[str]] = {sec: [] for sec in SECTION_ORDER}
    current: str | None = None
    for line in unreleased_lines:
        stripped = line.strip()
        if stripped in sections:
            current = stripped
            continue
        if stripped.startswith("### "):
            if stripped not in sections:
                sections[stripped] = []
            current = stripped
            continue
        if current is not None and stripped and stripped != "---":
            sections[current].append(line.rstrip())
    return sections


def update_changelog_content(
    content: str,
    subject: str,
    file_count: int,
    today: str,
    repo_root: Path,
) -> tuple[str, str, str]:
    lines = content.splitlines()
    latest = find_latest_version(lines, repo_root)
    bump_level, target_section = classify_commit(subject)
    new_tag, new_semver = bump_version(latest, bump_level)

    entry = f"- {subject}（共異動 {file_count} 個檔案）"

    unreleased_idx: int | None = None
    for idx, line in enumerate(lines):
        if UNRELEASED_HEADER_RE.match(line):
            unreleased_idx = idx
            break

    if unreleased_idx is not None:
        next_header_idx = len(lines)
        for idx in range(unreleased_idx + 1, len(lines)):
            if lines[idx].startswith("## "):
                next_header_idx = idx
                break

        prefix_lines = lines[: unreleased_idx + 1]
        unreleased_body = lines[unreleased_idx + 1 : next_header_idx]
        rest_lines = lines[next_header_idx:]
    else:
        first_ver_idx = len(lines)
        for idx, line in enumerate(lines):
            if line.startswith("## "):
                first_ver_idx = idx
                break
        prefix_lines = lines[:first_ver_idx]
        if prefix_lines and prefix_lines[-1].strip() != "":
            prefix_lines.append("")
        prefix_lines.append("## [Unreleased]")
        unreleased_body = []
        rest_lines = lines[first_ver_idx:]

    sections = parse_unreleased_sections(unreleased_body)
    if entry not in sections[target_section]:
        sections[target_section].append(entry)

    release_block: list[str] = ["", f"## [{new_tag}] - {today}"]
    ordered_keys = list(SECTION_ORDER) + [k for k in sections if k not in SECTION_ORDER]
    first_section = True
    for sec in ordered_keys:
        items = sections.get(sec, [])
        if not items:
            continue
        if not first_section:
            release_block.append("")
        release_block.append(sec)
        release_block.extend(items)
        first_section = False

    output_lines = list(prefix_lines) + release_block
    if rest_lines:
        output_lines.append("")
        output_lines.extend(rest_lines)

    return "\n".join(output_lines) + "\n", new_tag, new_semver


def sync_auxiliary_version_files(repo_root: Path, semver: str) -> list[str]:
    """若根目錄存在 VERSION 或含 version 欄位的 package.json，同步更新並回傳需 git add 的檔名清單。"""
    updated_files: list[str] = []

    version_file = repo_root / "VERSION"
    if version_file.is_file():
        current = version_file.read_text(encoding="utf-8-sig", errors="replace").strip()
        if current != semver:
            version_file.write_text(f"{semver}\n", encoding="utf-8", newline="\n")
            updated_files.append("VERSION")

    pkg_file = repo_root / "package.json"
    if pkg_file.is_file():
        raw = pkg_file.read_text(encoding="utf-8-sig")
        new_raw, count = PKG_VERSION_RE.subn(rf"\g<1>{semver}\g<2>", raw, count=1)
        if count > 0 and new_raw != raw:
            pkg_file.write_text(new_raw, encoding="utf-8", newline="\n")
            updated_files.append("package.json")

    return updated_files


def amend_files_into_head(repo_root: Path, files: list[str]) -> bool:
    """將更新後的檔案加入並併入剛剛的同一次 commit（--amend --no-edit --no-verify）。"""
    add_res = run_git(["add", *files], repo_root)
    if add_res.returncode != 0:
        print(f"[git-hook] git add 失敗：{add_res.stderr.strip()}", file=sys.stderr)
        return False

    env = os.environ.copy()
    env["PERSONAL_CHANGELOG_HOOK_RUNNING"] = "1"
    amend_res = run_git(["commit", "--amend", "--no-edit", "--no-verify"], repo_root, env=env)
    if amend_res.returncode != 0:
        print(f"[git-hook] git commit --amend 失敗：{amend_res.stderr.strip()}", file=sys.stderr)
        return False
    return True


def main() -> int:
    repo_root = get_repo_root()
    changelog_path = repo_root / "CHANGELOG.md"
    if not changelog_path.is_file():
        return 0

    if is_merge_or_rebase(repo_root):
        return 0

    subject, full_msg = get_head_commit_message(repo_root)
    if (
        not subject
        or subject.startswith("Merge ")
        or subject.startswith("Revert ")
        or "[skip-version]" in full_msg
        or "[skip-changelog]" in full_msg
    ):
        return 0

    manual_semver = find_manual_version_bump(repo_root)
    if manual_semver is not None:
        synced = sync_auxiliary_version_files(repo_root, manual_semver)
        if synced and amend_files_into_head(repo_root, synced):
            print(
                f"[git-hook] 偵測到 CHANGELOG.md 已手動新增版號 v{manual_semver}，已同步更新 {', '.join(synced)} 並併入本次 commit。"
            )
        else:
            print("[git-hook] 偵測到 CHANGELOG.md 已手動新增版號，略過自動更新。")
        return 0

    committed = run_git(
        ["diff-tree", "--no-commit-id", "--name-only", "-r", "--root", "HEAD"], repo_root
    ).stdout.splitlines()
    ignored_for_count = {"CHANGELOG.md", "VERSION", "package.json"}
    counted_files = [f for f in committed if f.strip() and f.strip() not in ignored_for_count]
    file_count = len(counted_files) if counted_files else len([f for f in committed if f.strip()])

    today = datetime.date.today().strftime("%Y-%m-%d")
    original = changelog_path.read_text(encoding="utf-8-sig")
    updated, new_tag, new_semver = update_changelog_content(
        original, subject, file_count, today, repo_root
    )

    changelog_path.write_text(updated, encoding="utf-8", newline="\n")
    files_to_amend = ["CHANGELOG.md"] + sync_auxiliary_version_files(repo_root, new_semver)
    if amend_files_into_head(repo_root, files_to_amend):
        print(
            f"[git-hook] 已自動更新 {', '.join(files_to_amend)} → [{new_tag}] - {today}（已併入同一次 commit）"
        )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
