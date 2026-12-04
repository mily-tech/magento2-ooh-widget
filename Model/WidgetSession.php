<?php
declare(strict_types=1);

namespace Mily\OohWidget\Model;

/**
 * A widget session opened at Mily.
 */
class WidgetSession
{
    /**
     * @param string $embedUrl The iframe's URL; it carries the session token
     * @param bool $pointRefused Whether Mily refused the saved point, so the session has none
     */
    public function __construct(
        private readonly string $embedUrl,
        private readonly bool $pointRefused = false
    ) {
    }

    /**
     * @return string
     */
    public function getEmbedUrl(): string
    {
        return $this->embedUrl;
    }

    /**
     * @return bool
     */
    public function isPointRefused(): bool
    {
        return $this->pointRefused;
    }
}
