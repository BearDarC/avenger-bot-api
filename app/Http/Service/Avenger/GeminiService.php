<?php

namespace App\Http\Service\Avenger;

use App\Ai\Agents\GroupChatAgent;
use App\Ai\DTO\GroupChatResponse;

class GeminiService
{
    public function __construct()
    {
    }



    /**
     * 呼叫 AI Agent 進行群組/頻道閒聊
     *
     * @param array $history 歷史訊息陣列，每項為包含 id, text, quote_token 的陣列
     * @param string|null $heroName 扮演的英雄名稱
     * @return \Laravel\Ai\Responses\StructuredAgentResponse|\ArrayAccess|array|null 成功時回傳結構化回應物件（支援陣列存取相容舊代碼），失敗時回傳 null
     */
    public function chat(array $history, ?string $heroName = null, ?string $customPrompt = null): mixed
    {
        $agent = GroupChatAgent::make($heroName, $customPrompt);

        return $agent->ask($history);
    }
}
