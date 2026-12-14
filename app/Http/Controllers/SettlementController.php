<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

use App\Models\Settlement\Settlement;

class SettlementController extends Controller
{
    public function index()
    {
        $settlements = Settlement::withFollowUpCounts()->where('profileid', current_user()->profile->id)
            ->orderByDesc('year')->orderByDesc('quarter')->orderByDesc('id')->get();
        $transferredTotal = (float) $settlements->where('status', 'transferred')->sum('total');
        $pendingTotal = (float) $settlements->where('status', 'pending')->sum('total');
        $outstanding = $settlements->where('status', 'carried_over')->where('skip_carryover_check', false); // merged rows are already counted in a later settlement
        $carriedTotal = (float) $outstanding->sum('total');
        $currentSettlement = $settlements->firstWhere('status', 'pending')
            ?? $outstanding->first()
            ?? $settlements->firstWhere('status', 'transferred');

        return view('customer.settlement.index', compact(
            'settlements', 'transferredTotal', 'pendingTotal', 'carriedTotal', 'outstanding', 'currentSettlement'
        ));
    }

    public function show($id)
    {
        try {
            $settlement = Settlement::with(['items', 'profile', 'slip', 'tax_invoice'])
                ->where('profileid', current_user()->profile->id)->findOrFail($id);
            return view('customer.settlement.show', compact('settlement'));
        }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return redirect()->route('settlements.index')->withErrors('Transaction ID ' . $id . ' not found');
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }
}
