<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts;

use App\Modules\Company\Models\Company;

/**
 * Optional pluggable hook if an external AI narration provider is added later.
 * The default BusinessQaService runs 100% locally with zero API fees.
 */
interface QaAiProviderInterface
{
    public function narrate(Company $company, string $question, array $structuredResult): string;
}
