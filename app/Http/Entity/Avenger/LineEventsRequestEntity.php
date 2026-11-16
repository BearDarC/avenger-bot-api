<?php

namespace App\Http\Entity\Avenger;

class LineEventsRequestEntity implements BotRequestInterface
{
    private string $type;
    private array $message;
    private string $webhookEventId;
    private array $deliveryContext;
    private array $source;
    private string $replyToken;
    private string $mode;

    /**
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @param string $type
     */
    public function setType(string $type): void
    {
        $this->type = $type;
    }

    /**
     * @return array
     */
    public function getMessage(): array
    {
        return $this->message;
    }

    /**
     * @param array $message
     */
    public function setMessage(array $message): void
    {
        $this->message = $message;
    }

    /**
     * @return string
     */
    public function getWebhookEventId(): string
    {
        return $this->webhookEventId;
    }

    /**
     * @param string $webhookEventId
     */
    public function setWebhookEventId(string $webhookEventId): void
    {
        $this->webhookEventId = $webhookEventId;
    }

    /**
     * @return array
     */
    public function getDeliveryContext(): array
    {
        return $this->deliveryContext;
    }

    /**
     * @param array $deliveryContext
     */
    public function setDeliveryContext(array $deliveryContext): void
    {
        $this->deliveryContext = $deliveryContext;
    }

    /**
     * @return array
     */
    public function getSource(): array
    {
        return $this->source;
    }

    /**
     * @param array $source
     */
    public function setSource(array $source): void
    {
        $this->source = $source;
    }

    /**
     * @return string
     */
    public function getReplyToken(): string
    {
        return $this->replyToken;
    }

    /**
     * @param string $replyToken
     */
    public function setReplyToken(string $replyToken): void
    {
        $this->replyToken = $replyToken;
    }

    /**
     * @return string
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * @param string $mode
     */
    public function setMode(string $mode): void
    {
        $this->mode = $mode;
    }

    public static function fromArray(array $lineEventsRequestData): self
    {
        $lineEventsRequestEntity = new self();
        $lineEventsRequestEntity->setType($lineEventsRequestData['type']);
        $lineEventsRequestEntity->setMessage($lineEventsRequestData['message'] ?? []);
        $lineEventsRequestEntity->setWebhookEventId($lineEventsRequestData['webhookEventId']);
        $lineEventsRequestEntity->setDeliveryContext($lineEventsRequestData['deliveryContext']);
        $lineEventsRequestEntity->setSource($lineEventsRequestData['source']);
        $lineEventsRequestEntity->setReplyToken($lineEventsRequestData['replyToken'] ?? '');
        $lineEventsRequestEntity->setMode($lineEventsRequestData['mode']);

        return $lineEventsRequestEntity;
    }
}