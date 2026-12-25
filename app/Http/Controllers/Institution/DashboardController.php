<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\InstitutionController;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends BaseInstitutionController
{
    public function __construct(public InstitutionController $legacyController) {}

    /**
     * Display the institution panel dashboard.
     */
    public function index(Request $request): View
    {
        return $this->legacyController->dashboard($request);
    }
}
