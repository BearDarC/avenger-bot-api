# 🛡️ AvengerBot (復仇者聯盟聊天機器人 - 後端)

這是一個用 **Laravel 13 (PHP 8.4)** 寫的群組互動機器人。

主要把原本乾扁單調的純文字訊息，全面改成精美又好點擊的卡片式介面 (LINE Flex Message)。專案內建了文字回合制 RPG 打王小遊戲、群組錯字糾察隊、英雄圖片庫，還串接了 **Google Gemini AI**，讓機器人會在群組聊天時自己抓話題突然插話吐槽。

- **LINE 機器人 ID**：`@rsj9080r`
- **使用技術**：PHP 8.4.28、Laravel 13、MySQL 8.0、Redis、LINE Messaging API、Discord PHP、Google Gemini (`laravel/ai`)

---

## 🎮 核心功能特色

### 1. 🤖 Gemini AI 智慧插話吐槽

以前的聊天機器人通常是一問一答，這個機器人會常駐在群組裡聽大家聊天：

- **自行抓對話爆點**：採用 Laravel 13 官方的 `laravel/ai` 套件，透過結構化輸出規格，讓 AI 自動判斷最近這幾句話有沒有值得回覆的話題點或吐槽點。
- **簡短幽默不洗版**：只要判定有爆點，AI 就會用 30 個字以內的繁體中文或台語插話回覆，講話精練、帶點幽默，不會長篇大論造成大家困擾。
- **精準引用回覆**：如果 AI 是想針對特定成員的發言吐槽，系統會抓取那則訊息的 LINE `quoteToken`，送出時自動標註引用該則訊息。
- **英雄人設與自訂性格**：機器人預設會以群組當前選擇的英雄口吻說話，也可以在管理後台幫特定群組填寫專屬的 Prompt 人設。
- **隨機發話門檻**：系統不會每句話都插話，會在一定次數內隨機擲骰子決定觸發時機，累積足夠對話才會讓 AI 評估是否發言，回覆後自動重置計數。

### 2. 🎴 好看好按的卡片介面 (Flex Message)

捨棄傳統機器人的大量純文字訊息，閱讀體驗乾淨俐落：

- **通知小紙條 (Toast)**：所有系統回饋（例如操作成功、格式錯誤）都做成單行小卡片，並搭配左側不同顏色的飾條：
    - 🟢 綠色：操作成功（選角完成、圖片上傳成功、加白名單）。
    - 🟠 橘色：警告提示（抓到錯字提醒）。
    - 🔴 紅色：防呆提醒（編號打錯、還沒開戰就按攻擊）。
- **輪播選單 (Carousel)**：英雄清單、功能選單等資訊都做成可左右滑動的橫向卡片，下方直接附帶按鈕，點一下系統就會代為送出指令，不需要每次自己打字。
- **動態戰鬥面板**：將雙方資訊濃縮在一張卡片內，英雄與 Boss 的血量 (HP) 與怒氣 (Rage) 都有動態進度條即時展示。

### 3. ⚔️ 文字回合制 RPG 打王系統

群組朋友無聊時可以隨時開打的冒險小遊戲：

- **數值與等級成長**：英雄與 Boss 各自擁有等級與能力曲線資料表，升級時會提升基礎生命值與攻擊防禦。
- **戰鬥判定機制**：
    - **暴擊率**：每回合普通攻擊有 1% 機率發動強大暴擊。
    - **Boss 動態被動**：Boss 每次挨打時會隨機擲骰子判定狀態，可能發呆、格擋減傷、閃避攻擊，或是破防反擊。
    - **怒氣大招**：攻擊或挨打都會增加怒氣值，當怒氣積滿 100 時，可以主動發動「大招」造成毀滅性傷害。
- **通關晉級**：擊敗 Boss 後可以獲取經驗值，英雄達標會自動升級；下次再召喚打王時，系統會自動安排更高等級的強敵。

### 4. 🖼️ 英雄圖片庫

- 輸入指令進入加圖模式後，直接傳圖片給機器人，系統會自動計算檔案的 MD5 雜湊值進行去重，避免重複儲存相同的圖片。
- 支援隨機抽圖指令，可以指定英雄抽卡，也提供忘記（刪除圖片）功能。
- 圖片統一透過 Laravel 安全路由分發 (`/UploadPhoto/{檔名}`)，兼顧存取彈性與實體路徑安全。

---

## 📜 常用指令手冊

### 🧭 基本與英雄指令

| 指令          | 說明                                   | 範例            |
| :------------ | :------------------------------------- | :-------------- |
| `?`           | 叫出功能總覽卡片選單                   | `?`             |
| `秀角`        | 瀏覽英雄清單卡片，點選按鈕即可一鍵選角 | `秀角`          |
| `選角 [編號]` | 綁定自己出戰的英雄                     | `選角 1`        |
| `加角 [名字]` | 新增一名英雄到角色清單                 | `加角 奇異博士` |

### ⚔️ 打王戰鬥指令

| 指令   | 說明                             | 備註                                         |
| :----- | :------------------------------- | :------------------------------------------- |
| `打王` | 召喚一隻 Boss 開始戰鬥           | 擊敗當前 Boss 後再次使用會遭遇下一等級的對手 |
| `資訊` | 查看雙方當前等級、血量條與怒氣條 | 戰鬥中可隨時查看                             |
| `攻擊` | 對 Boss 發動普通攻擊             | 怒氣滿 100 時會自動升級成大招                |
| `大招` | 當怒氣達 100 時手動施放          | 造成巨量傷害，未滿 100 無法使用              |
| `治療` | 替自己恢復生命值                 | 回合內依然會受到 Boss 攻擊                   |
| `防禦` | 擺出防禦姿態                     | 減輕本回合受到的傷害                         |

### 🖼️ 英雄圖片庫指令

| 指令                    | 說明                                                   |
| :---------------------- | :----------------------------------------------------- |
| `加圖` 或 `加圖 [編號]` | 進入圖片上傳模式，接著直接傳照片給機器人即可綁定該英雄 |
| `抽` 或 `抽 [編號]`     | 隨機抽出目前英雄（或指定編號英雄）的一張圖片           |
| `忘記`                  | 刪除目前英雄綁定的圖片                                 |

### 🔍 錯字與排行榜指令

| 指令                    | 說明                               | 範例                  |
| :---------------------- | :--------------------------------- | :-------------------- |
| `錯字 [錯字] -> [正字]` | 把錯字收錄進字典庫                 | `錯字 應急 -> 應急`   |
| `白名單 [詞彙]`         | 加入白名單，之後檢查會自動略過該詞 | `白名單 睡覺的`       |
| `錯字排行 [時間]`       | 顯示群組前 5 名錯字榜              | `錯字排行 本週`       |
| `我的錯字 [時間]`       | 查自己最常打錯的字有哪些           | `我的錯字 這個月`     |
| `查錯字 @某人 [時間]`   | 查被標記的人常打錯什麼字           | `查錯字 @王小明 上週` |
| `熱門錯字 [時間]`       | 查看群組最常出現的錯字排行榜       | `熱門錯字 全部`       |

> 💡 時間參數可搭配：`全部`、`這週`、`本週`、`上週`、`本月`、`上月`、`今年`、`去年` 等。

---

## 📂 專案架構怎麼跑

### 主要目錄

```text
CharliePHP/AvengerBot/
├── app/
│   ├── Ai/
│   │   ├── Agents/GroupChatAgent.php       # Gemini AI 角色設定與 JSON 回應格式
│   │   └── DTO/GroupChatResponse.php       # AI 回應資料物件
│   ├── Console/Commands/
│   │   └── TelegramSetWebhook.php          # 設定 Telegram Webhook 的 Artisan 指令
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── BotWebhookController.php    # LINE / Telegram Webhook 入口（驗完簽章就丟 Queue）
│   │   │   └── Backend/                    # Vue 後台用的 API（都要帶 X-Admin-Token）
│   │   │       ├── AuthApiController.php
│   │   │       ├── BackendApiController.php
│   │   │       ├── BossApiController.php
│   │   │       ├── BossLevelApiController.php
│   │   │       ├── HeroApiController.php
│   │   │       ├── HeroLevelApiController.php
│   │   │       └── TypoApiController.php
│   │   ├── Entity/Avenger/
│   │   │   ├── BotRequestInterface.php     # 跨平台訊息介面
│   │   │   ├── LineEventsRequestEntity.php # LINE Webhook 事件封裝
│   │   │   └── TelegramRequestEntity.php   # Telegram Update 事件封裝
│   │   └── Service/Avenger/
│   │       ├── BattleService.php           # RPG 打王戰鬥計算（血量、怒氣、暴擊、被動）
│   │       ├── CommandService.php          # 指令分流（LINE 跟 Telegram 共用這套邏輯）
│   │       ├── GeminiService.php           # 呼叫 Gemini AI 的服務層
│   │       ├── LineMessageService.php      # 組裝 LINE Flex 卡片並呼叫 Reply API
│   │       ├── MessageSenderInterface.php  # 各平台發訊介面
│   │       ├── TelegramMessageService.php  # Telegram 訊息與按鈕封裝
│   │       └── WelcomeService.php          # 判斷訊息/加群事件並轉交對應處理
│   ├── Jobs/
│   │   └── ProcessBotWebhook.php           # 真正處理機器人訊息的背景 Job
│   ├── Models/                             # 資料庫 Model
│   └── Providers/
│       └── AppServiceProvider.php          # Scramble API 文件過濾與瀏覽權限設定
├── config/
│   ├── scramble.php                        # OpenAPI (Swagger) 文件設定
│   └── services.php                        # LINE / Telegram / Gemini 金鑰與設定
├── routes/
│   ├── api.php                             # Webhook 與後台 API 路由
│   └── web.php                             # 圖片讀取與 Vue SPA 導向路由
├── tests/Feature/                          # PHPUnit 功能測試（後台 CRUD、LINE 驗簽、文件權限）
├── .gitlab-ci.yml                          # GitLab CI 設定（Push / MR 自動跑檢查跟測試）
├── docker-compose.yml                      # Apache + PHP 8.4 + MySQL 8.0 + Redis
└── Dockerfile                              # 打包映像檔與 Supervisor（同時管 Apache 跟 Queue）
```

### 訊息跟後台是怎麼串起來的

1. **Webhook 先丟 Queue 再處理**：LINE 或 Telegram 的 Webhook 進來時，Controller 會先驗證請求來源，確認沒問題就直接把事件丟進 Queue 並回 `200 OK`，才不會讓平台等太久逾時。
2. **背景 Worker 慢慢跑**：Docker 容器裡的 `supervisord` 會同時開著 Apache 跟 `queue:work`，背景接到任務後再去跑指令分流跟訊息回覆。
3. **後台 API 授權保護**：提供給 Vue 後台使用的 API，需搭配管理員授權驗證才能操作。

---

## 📖 OpenAPI (Swagger) API 文件怎麼開

這份文件是用 **`dedoc/scramble`** 直接掃描後台 API 生出來的（已排除 Webhook 入口），方便在本機看格式跟測 API：

- **僅限本機瀏覽（資安考量）**：為了避免把後台 API 結構暴露在公開網路上，文件頁面設定**只有 `.env` 是 `APP_ENV=local` 才看得到**，正式環境預設關閉。
- **怎麼測試需要登入的 API**：本機開啟後，在頁面右上角點 **Authorize**，填入管理員授權 Token 就能直接按 Try it out 測試。
- **本機網址**：
  - 互動式文件介面：`http://localhost:8000/docs/api`
  - 原始 JSON：`http://localhost:8000/docs/api.json`
- **匯出靜態 `openapi.json`**（供本機展示或匯入 Postman 用，已列入 `.gitignore` 避免誤傳至公開倉庫）：

  ```bash
  php artisan scramble:export --path=openapi.json
  ```

---

## 🧪 本機怎麼跑測試

測試是用 **PHPUnit 11** 搭 SQLite 記憶體資料庫（寫在 `phpunit.xml`），不用另外開 MySQL，也不會真的發請求去打 LINE 伺服器（LINE Reply API 已經用 `Http::fake()` 假資料接起來了）。

```bash
# 如果你的 php.ini 已經有開 pdo_sqlite，直接跑這行就好
php artisan test --testdox

# 如果本機 php.ini 還沒開 pdo_sqlite，用這行動態帶入副檔模組
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --testdox

# 檢查排版風格 (Laravel Pint) 與 OpenAPI 解析
./vendor/bin/pint --test app/Http/Controllers/Backend app/Http/Controllers/BotWebhookController.php app/Http/Service/Avenger/LineMessageService.php app/Providers/AppServiceProvider.php routes/api.php tests
php artisan scramble:analyze
```

根目錄的 `.gitlab-ci.yml` 已經接好了，之後只要 Push 或發 Merge Request 到 GitLab，CI 就會自動幫忙跑完語法檢查、Pint、Scramble 解析跟全部 PHPUnit 測試。

---

## 📜 版本更新記錄

詳細的過往版本變更與更新歷程，請參閱 [CHANGELOG.md](./CHANGELOG.md)。
