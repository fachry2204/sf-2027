<?php

namespace App\V2\Domains\Common\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Services\ContractService;

class ContractController extends Controller
{
    /**
     * Stream the full agreement — body followed by the addendum (Lampiran) —
     * for an existing contract, dispatched on its type.
     */
    public function pdf(Contract $contract)
    {
        $file = match ($contract->type) {
            'aggregator' => ContractService::generateAggregatorPdfWithAddendum($contract, false),
            'publishing' => ContractService::generatePublishingContractPdfWithAddendum($contract, false),
            default => abort(404),
        };

        return response($file)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $contract->docnum . '"');
    }
}
