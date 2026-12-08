<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\Campus;

class CurrentPreEnrollmentPeriod
{
    public function __construct(private readonly ActivePreEnrollmentWindow $windows) {}

    public function get(?Campus $campus = null): AcademicPeriod
    {
        return $this->windows->currentPeriod($campus ?? app(CampusContext::class)->central());
    }
}
