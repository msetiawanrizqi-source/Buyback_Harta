<?php

namespace App\Http\Controllers;

use App\Models\BuybackTransaction;
use App\Models\InspectionRecommendation;
use App\Models\Printer;
use Illuminate\View\View;

class PrinterController extends Controller
{
    public function receipt(BuybackTransaction $transaction, Printer $printer): View
    {
        $this->authorizeTransactionPrint($transaction);
        abort_unless($printer->status === 'active', 404);

        return $this->renderReceipt($transaction);
    }

    public function deviceReceipt(BuybackTransaction $transaction): View
    {
        $this->authorizeTransactionPrint($transaction);

        return $this->renderReceipt($transaction);
    }

    private function renderReceipt(BuybackTransaction $transaction): View
    {
        $transaction->load([
            'channel',
            'creator',
            'items.goldType',
            'items.inspection.inspector.department',
            'items.inspection.details.checklist',
        ]);

        $recommendations = $transaction->inspectionRecommendationsForHistory()
            ?? InspectionRecommendation::query()
                ->where('is_active', true)
                ->orderBy('recommendation_id')
                ->get(['minimum_score', 'maximum_score', 'recommendation_text']);

        return view('filament.pages.buyback-transaction-receipt', [
            'transaction' => $transaction,
            'recommendations' => $recommendations,
        ]);
    }

    private function authorizeTransactionView(): void
    {
        abort_unless(
            auth()->user()?->can('dashboard.view') || auth()->user()?->can('transactions.view'),
            403,
        );
    }

    private function authorizeTransactionPrint(BuybackTransaction $transaction): void
    {
        $this->authorizeTransactionView();
        abort_unless($transaction->isCompleted(), 403);
    }
}
