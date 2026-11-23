<?php

declare(strict_types=1);

$rawMsg = trim((string) shell_exec('git log -1 --pretty=%B'));
if ($rawMsg === '') {
    exit(0);
}

$firstLine = trim(strtok($rawMsg, "\r\n") ?: '');
if ($firstLine === '') {
    exit(0);
}

// 跳過 Merge、Revert 或明確標記 [skip-version] 的 commit
$parentCount = count(array_filter(explode(' ', trim((string) shell_exec('git log -1 --pretty=%P')))));
if (
    $parentCount > 1 ||
    str_starts_with($firstLine, 'Merge ') ||
    str_starts_with($firstLine, 'Revert ') ||
    str_contains($rawMsg, '[skip-version]')
) {
    exit(0);
}

// 讀取並解析 VERSION
$versionFile = 'VERSION';
$currentVersion = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : '0.0.0';
if (!preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $currentVersion, $matches)) {
    $major = 0;
    $minor = 0;
    $patch = 0;
} else {
    $major = (int) $matches[1];
    $minor = (int) $matches[2];
    $patch = (int) $matches[3];
}

// 規則 B：依 Commit 前綴決定升版與 CHANGELOG 分類
if (str_contains($firstLine, '[重大]') || str_contains($firstLine, '[架構]')) {
    $major++;
    $minor = 0;
    $patch = 0;
    $section = '### 重大變更 (Breaking)';
} elseif (str_contains($firstLine, '[新增]')) {
    $minor++;
    $patch = 0;
    $section = '### 新增 (Added)';
} elseif (str_contains($firstLine, '[修正]')) {
    $patch++;
    $section = '### 修正 (Fixed)';
} elseif (str_contains($firstLine, '[移除]') || str_contains($firstLine, '[刪除]')) {
    $patch++;
    $section = '### 移除 (Removed)';
} else {
    $patch++;
    $section = '### 調整 (Changed)';
}

$newVersion = "{$major}.{$minor}.{$patch}";
file_put_contents($versionFile, $newVersion . "\n");

// 清理前綴標籤作為項目描述
$description = trim((string) preg_replace('/^\[[^\]]+\]\s*/u', '', $firstLine));
if ($description === '') {
    $description = $firstLine;
}

$date = date('Y-m-d');
$entry = "## [v{$newVersion}] - {$date}\n\n{$section}\n- {$description}\n\n---\n\n";

$changelogFile = 'CHANGELOG.md';
if (is_file($changelogFile)) {
    $changelog = (string) file_get_contents($changelogFile);
    $changelog = str_replace("\r\n", "\n", $changelog);

    if (preg_match('/^## \[v/m', $changelog, $posMatch, PREG_OFFSET_CAPTURE)) {
        $offset = $posMatch[0][1];
        $changelog = substr($changelog, 0, $offset) . $entry . substr($changelog, $offset);
    } else {
        $changelog = rtrim($changelog) . "\n\n" . $entry;
    }
    file_put_contents($changelogFile, $changelog);
} else {
    file_put_contents($changelogFile, "# 版本更新記錄 (Changelog)\n\n---\n\n" . $entry);
}

// 將更新後的 VERSION 與 CHANGELOG.md 併入剛剛的 commit
exec('git add VERSION CHANGELOG.md');
exec('git commit --amend --no-edit --no-verify');
