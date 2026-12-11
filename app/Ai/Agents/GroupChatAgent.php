<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * 群組閒聊 AI Agent
 *
 * 採用 Laravel 13 官方 AI SDK (laravel/ai) 架構
 * 封裝角色人設 (instructions)、結構化輸出規格 (schema) 與自動多模型調用。
 */
class GroupChatAgent implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        protected ?string $heroName = null,
        protected ?string $customPrompt = null
    ) {}

    /**
     * 靜態工廠方法，支援鏈式調用
     */
    public static function make(?string $heroName = null, ?string $customPrompt = null): static
    {
        return new static($heroName, $customPrompt);
    }

    /**
     * 設定扮演的英雄名稱
     */
    public function forHero(string $heroName): static
    {
        $this->heroName = $heroName;
        return $this;
    }

    /**
     * 設定自訂提示詞
     */
    public function withCustomPrompt(?string $customPrompt): static
    {
        $this->customPrompt = $customPrompt;
        return $this;
    }

    /**
     * 取得使用的模型名稱
     */
    public function model(): string
    {
        return (string) config('services.gemini.model', 'gemini-4-hydrogen');
    }

    /**
     * 取得指定 Provider 的額外選項（設定 Gemini thinking_level）
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        if ($provider !== Lab::Gemini && $provider !== 'gemini') {
            return [];
        }

        $thinkingLevel = config('services.gemini.thinking_level', 'low');

        return filled($thinkingLevel) ? ['thinking_level' => $thinkingLevel] : [];
    }

    /**
     * 定義 Agent 遵循的指令與角色設定 (System Instructions)
     */
    public function instructions(): string
    {
        $coreRules = [
            "1. 請評估最近的對話內容是否有值得回覆的話題點、吐槽點或爆點。若是無意義的打招呼、純表情符號、極度瑣碎無趣的內容，請將 is_interesting 設為 false，並將 reply 與 reply_to_index 設為 -1。",
            "2. 若有值得回覆的爆點，請將 is_interesting 設為 true，並在 reply 填入回覆內容。回覆必須非常簡短，嚴格限制在 30 個繁體中文字以內，越精煉越好。",
            "3. 回覆時可以使用繁體中文與台語（台語可用漢字或常見諧音），若回覆中包含英文，請使用簡單常見的英文單字即可。"
        ];

        if (!empty($this->customPrompt)) {
            $instruction = $this->customPrompt . "\n\n"
                . "請閱讀以下最近的對話紀錄（JSON 陣列格式），並根據上述指示，突然插入對話回覆一句話。\n";
            $coreRules[] = "4. 必須判定你這句回覆最想針對對話紀錄中的哪一則訊息進行回覆/吐槽。請在 reply_to_index 欄位填寫該訊息的 id 欄位值（必須為整數，例如 0, 1, 2...）。如果是對大家說的、沒有特定針對哪一則訊息，則 reply_to_index 填寫 -1。";
        } else {
            $instruction = "你是一個聊天機器人。現在，你正身處一個群組聊天中。你所扮演的角色是【{$this->heroName}】。\n"
                . "請閱讀以下最近的對話紀錄（JSON 陣列格式），並以該英雄角色的性格與說話語氣，突然插入對話回覆一句話。\n";
            $coreRules[] = "4. 若有回覆，要自然、幽默、毒舌或溫暖，符合角色設定並能回應或挑戰聊天內容的重點。";
            $coreRules[] = "5. 必須判定你這句回覆最想針對對話紀錄中的哪一則訊息進行回覆/吐槽。請在 reply_to_index 欄位填寫該訊息的 id 欄位值（必須為整數，例如 0, 1, 2...）。如果是對大家說的、沒有特定針對哪一則訊息，則 reply_to_index 填寫 -1。";
        }

        return $instruction . "【核心原則】：\n" . implode("\n", $coreRules);
    }

    /**
     * 定義結構化輸出格式 (Structured Output Schema)
     * Laravel 官方規格，由底層模型自動進行強型別保證
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'is_interesting' => $schema
                ->boolean()
                ->description('此對話是否有話題點、吐槽點或爆點值得你插話回覆。如果是，設為 true；如果無聊或無爆點，設為 false。')
                ->required(),
            'reply' => $schema
                ->string()
                ->description('最終的聊天回覆內容，必須限制在 30 個中文字以內。若 is_interesting 為 false 則填空字串。')
                ->required(),
            'reply_to_index' => $schema
                ->integer()
                ->description('此回覆所針對/想要回應的對話紀錄中的訊息 id 欄位值 (例如 0, 1, 2...)。型態為整數。若無特定針對對象，填 -1。')
                ->required(),
        ];
    }

    /**
     * 執行閒聊評估
     *
     * @param array $history 對話紀錄
     * @return StructuredAgentResponse|null
     */
    public function ask(array $history): ?StructuredAgentResponse
    {
        if (empty($this->heroName) && empty($this->customPrompt)) {
            return null;
        }

        try {
            $historyString = json_encode($history, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $promptText = "以下是最近的對話紀錄：\n" . $historyString;

            /** @var StructuredAgentResponse $response */
            $response = $this->prompt($promptText);

            return $response;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[GroupChatAgent] 官方 AI 調用失敗: ' . $e->getMessage());
            return null;
        }
    }
}
