<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class LegalPageController extends Controller
{
    public function privacy(): View
    {
        return view('legal.privacy', $this->sharedViewData());
    }

    public function terms(): View
    {
        return view('legal.terms', $this->sharedViewData());
    }

    public function dataDeletion(): View
    {
        return view('legal.data-deletion', $this->sharedViewData());
    }

    /**
     * @return array{contactEmail: string, entityName: string, companyTradeName: string, companyLegalName: string, lastUpdated: string}
     */
    private function sharedViewData(): array
    {
        return [
            'contactEmail' => (string) config('legal.contact_email', 'contato@nossovoto.com.br'),
            'entityName' => (string) config('legal.entity_name', 'Nosso Voto'),
            'companyTradeName' => (string) config('legal.company_trade_name', 'Realloc Sistemas'),
            'companyLegalName' => (string) config('legal.company_legal_name', 'Ronaldo Barros da Costa Junior'),
            'lastUpdated' => (string) config('legal.last_updated', '25/12/2026'),
        ];
    }
}
