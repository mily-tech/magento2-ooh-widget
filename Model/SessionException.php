<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

/**
 * A widget session could not be opened.
 */
class SessionException extends \RuntimeException
{
    /**
     * @param string $errorCode Mily's error code, or one of ours: missing_api_key, network_error, http_error,
     *     invalid_response
     */
    public function __construct(private readonly string $errorCode)
    {
        parent::__construct('Mily widget session failed: ' . $errorCode);
    }

    /**
     * Error code, safe to log and show in the admin.
     *
     * @return string
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
