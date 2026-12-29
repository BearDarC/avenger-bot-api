# AGENTS.md — avenger-bot-api

LINE／Telegram 群組聊天機器人的後端，提供回合制打王小遊戲、英雄圖庫和 AI 插話吐槽，也提供管理後台所需的 API。

- **技術**：Laravel 13、PHP 8.4、MySQL、Redis、Google Gemini
- **注意**：`public/backend-vue/` 是管理後台的建置產物，不要手動修改。

## 搭配的 repo

- `avenger-bot-admin`：管理後台網頁，建置後放到本專案

## Commit 規範

- **同步更新 Changelog**：每次 commit 都要依本次變更內容，用台灣繁體中文寫摘要，分類至 `Added`／`Changed`／`Removed`，並視變更幅度更新版本號（遵循 Keep a Changelog 格式），寫入根目錄 `CHANGELOG.md`，納入同一次 commit。
  - 內建 Git Hook（`.githooks/post-commit`）會依 commit 標題自動遞增版號、歸檔 `[Unreleased]`，並同步根目錄的 `VERSION`／`package.json`（若存在）。首次 clone 或換機器時，先執行 `git config core.hooksPath .githooks` 啟用。
  - 要略過自動升版時，在 commit 訊息加入 `[skip-version]` 或 `[skip-changelog]`。
- **不加代筆標註**：commit 訊息與 PR 說明只寫變更內容，不得加入任何 AI 或工具的署名，例如 `Co-Authored-By`、`Generated with`。

## 用語

- 所有文件、說明與 Changelog 一律使用台灣繁體中文與慣用語。
