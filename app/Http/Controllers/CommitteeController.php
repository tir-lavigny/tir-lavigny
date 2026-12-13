<?php

namespace App\Http\Controllers;

use Inertia\Response;

class CommitteeController extends Controller
{
    public function __invoke(): Response
    {
        return $this->renderInertia('Committee', [
            'og' => [
                'title' => 'Comité'.config('seo.separator').config('seo.title'),
                'description' => 'Les membres du comité de la Société de tir de Lavigny.',
                'image' => asset('/images/og-front-drone.webp'),
                'type' => 'website',
            ],
            'breadcrumbs' => [
                ['title' => 'Accueil', 'href' => route('home')],
                ['title' => 'Comité', 'href' => route('committee')],
            ],
        ]);
    }
}
