<?php

declare(strict_types=1);

namespace CryptoChief\Processing\Dto;

final class BatchItemResult extends BaseDto
{
    public function __construct(
        public readonly int $index = 0,
        public readonly ?string $orderId = null,
        public readonly ?string $status = null,
        public readonly ?string $uuid = null,
        public readonly ?string $error = null,
        public readonly ?int $httpStatus = null,
    ) {}

    /**
     * True for HTTP 502 and 429. Retry batch execute items with the same order_id.
     */
    public function isRetryable(): bool
    {
        return $this->httpStatus === 502 || $this->httpStatus === 429;
    }
}
