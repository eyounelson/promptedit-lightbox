<?php

namespace App\Http\Controllers;

use App\Actions\Admin\BuildAdminReportAction;
use App\Exceptions\ProviderException;
use App\Http\Requests\AdminReportRequest;
use App\Services\Generation\GenerationProviderFactory;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    public function __invoke(AdminReportRequest $request, BuildAdminReportAction $buildAdminReport): Response
    {
        try {
            $providerCosts = GenerationProviderFactory::make(config('lightbox.provider'))->usage($request->from(), $request->to());
        } catch (ProviderException) {
            $providerCosts = null;
        }

        return Inertia::render('admin/Report', [
            'from' => $request->from()->toDateString(),
            'to' => $request->to()->toDateString(),
            'maxDays' => AdminReportRequest::MaxDays,
            'isComparable' => $providerCosts !== null,
            ...$buildAdminReport->execute($request->from(), $request->to(), $providerCosts),
        ]);
    }
}
