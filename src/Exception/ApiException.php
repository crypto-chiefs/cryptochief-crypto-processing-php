<?php

declare(strict_types=1);

namespace CryptoChief\Processing\Exception;

use CryptoChief\Processing\ErrorCode;

/**
 * A typed Crypto Chief error response.
 *
 * `errorCode` is the machine-readable identifier to branch on, whichever envelope shape
 * the API used:
 *
 *   - {"ok":false,"error":"<CODE>","msg":"<sentence>"}
 *   - {"ok":false,"error":"SERVICE_ERROR","msg":"<CODE>"}
 *   - {"data":null,"error":{"status":...,"name":...,"message":"<sentence>","details":{"code":"<CODE>"}}}
 *   - an order body: {"id":...,"status":...,"error_code":"<CODE>","error":"<sentence>"} -
 *     `error_code` wins over the other shapes wherever it appears.
 *
 * All resolve to `<CODE>`, so every `ErrorCode` case is directly comparable. Without
 * `details.code` the code is `error.name`; a body without a code gives `HTTP_<status>`:
 *
 *     try {
 *         $client->payouts()->execute($req);
 *     } catch (ApiException $e) {
 *         if ($e->errorCode === ErrorCode::InsufficientFunds->value) {
 *             // top up and retry
 *         }
 *     }
 *
 * `getMessage()` carries the human-readable sentence the API sent alongside the code, and
 * `$raw` the untouched response body, `$serverTime` the `server_time` from the body (Unix
 * seconds; sent with `SIGNATURE_TIMESTAMP_OUT_OF_RANGE`), otherwise null. `$originalStatus` is the
 * real status of the failure when the gateway replaced a 5xx with another one (header
 * `X-CC-Original-Status`), otherwise null.
 *
 * The field is named `errorCode` (not `code`) because the parent `\Exception` already
 * declares a non-readonly `$code` property of type `int`, and PHP 8.1 forbids redeclaring
 * it as a `readonly string`.
 */
class ApiException extends CryptoChiefException
{
    private const RETRYABLE_STATUSES = [502, 503, 504];

    public readonly string $errorCode;
    public readonly int $httpStatus;
    public readonly ?string $raw;
    public readonly ?int $serverTime;
    public readonly ?int $originalStatus;

    public function __construct(
        string|ErrorCode $code,
        int $httpStatus = 0,
        ?string $message = null,
        ?string $raw = null,
        ?int $serverTime = null,
        ?int $originalStatus = null
    ) {
        $this->errorCode = $code instanceof ErrorCode ? $code->value : $code;
        $this->httpStatus = $httpStatus;
        $this->raw = $raw;
        $this->serverTime = $serverTime;
        $this->originalStatus = $originalStatus;
        parent::__construct(self::format($httpStatus, $this->errorCode, $message));
    }

    private static function format(int $status, string $code, ?string $message): string
    {
        if ($status === 0) {
            return 'cryptochief: ' . $code;
        }
        if ($message !== null && $message !== '' && $message !== $code) {
            return sprintf('cryptochief: %d %s: %s', $status, $code, $message);
        }

        return sprintf('cryptochief: %d %s', $status, $code);
    }

    /**
     * True for HTTP 502, 503, 504, for HTTP 429 whose `$originalStatus` is 502, 503 or 504 or
     * whose code is `PAYOUT_FUNDS_BUSY` or starts with `FAILED_TO_`, and for a network error
     * of this client (no response, or its body could not be read). False for every other
     * status, 500 included, also when its body carries the code `NETWORK_ERROR`.
     */
    public function isRetryable(): bool
    {
        return in_array($this->httpStatus, self::RETRYABLE_STATUSES, true)
            || ($this->errorCode === ErrorCode::NetworkError->value && $this->raw === null)
            || ($this->httpStatus === 429 && (
                in_array($this->originalStatus, self::RETRYABLE_STATUSES, true)
                || $this->errorCode === ErrorCode::PayoutFundsBusy->value
                || str_starts_with($this->errorCode, 'FAILED_TO_')
            ));
    }
}
