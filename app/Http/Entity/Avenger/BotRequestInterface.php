<?php

namespace App\Http\Entity\Avenger;

interface BotRequestInterface
{
    public function getType(): string;

    public function getMessage(): array;

    public function getSource(): array;

    public function getReplyToken(): string;
}
