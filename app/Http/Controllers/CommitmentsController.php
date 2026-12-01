<?php

namespace App\Http\Controllers;

use App\Actions\Commitments;
use Inertia\Inertia;
use Inertia\Response;

class CommitmentsController extends Controller
{
    public function index(Commitments $commitments): Response
    {
        return Inertia::render('commitments/Index', $commitments->handle());
    }
}
