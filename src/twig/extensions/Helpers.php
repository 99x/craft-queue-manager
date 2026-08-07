<?php

namespace NinetyNineX\craftqueuemanager\twig\extensions;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class Helpers extends AbstractExtension
{
    public const STATUS_FAILED = 'Failed';
    public const STATUS_PROCESSING = 'Processing';
    public const STATUS_DELAYED = 'Delayed';
    public const STATUS_PENDING = 'Pending';

    public function getFunctions()
    {
        return [
            new TwigFunction('get_job_status', [$this, 'getJobStatus']),
        ];
    }

    public function getJobStatus(array $job, bool $html = true): string
    {
        if ($job['fail']) {
            return $html ? '<span class="failed">' . self::STATUS_FAILED . '</span>' : self::STATUS_FAILED;
        } elseif ($job['dateReserved']) {
            return $html ? '<span class="processing">' . self::STATUS_PROCESSING . '</span>' : self::STATUS_PROCESSING;
        } elseif ($job['delay']) {
            return $html ? '<span class="delayed">' . self::STATUS_DELAYED . '</span>' : self::STATUS_DELAYED;
        } else {
            return $html ? '<span class="pending">' . self::STATUS_PENDING . '</span>' : self::STATUS_PENDING;
        }
    }
}
