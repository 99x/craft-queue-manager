<?php

namespace seeds\craftqueuemanager\twig\extensions;

use Craft;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class Helpers extends AbstractExtension
{
    const STATUS_FAILED     = 'Failed';
    const STATUS_PROCESSING = 'Processing';
    const STATUS_DELAYED    = 'Delayed';
    const STATUS_PENDING    = 'Pending';

    public function getFunctions()
    {
        return [
            new TwigFunction('get_job_status', [$this, 'getJobStatus']),
        ];
    }

    public function getJobStatus(array $job): string
    {
        if ($job['fail']) {
            return '<span class="error">' . self::STATUS_FAILED . '</span>';
        } elseif ($job['dateReserved']) {
            return '<span class="processing">' . self::STATUS_PROCESSING . '</span>';
        } elseif ($job['delay']) {
            return '<span class="delayed">' . self::STATUS_DELAYED . '</span>';
        } else {
            return '<span class="pending">' . self::STATUS_PENDING . '</span>';
        }
    }
}