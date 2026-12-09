<?php

namespace App\Http\Controllers;

use Inertia\Response;

class HonoraryMembersController extends Controller
{
    public function __invoke(): Response
    {
        return $this->renderInertia('HonoraryMembers', [
            'og' => [
                'title' => "Membres d'honneur".config('seo.separator').config('seo.title'),
                'description' => "Les membres d'honneur de la Société de tir de Lavigny.",
                'image' => asset('/images/og-front-drone.webp'),
                'type' => 'website',
            ],
            'breadcrumbs' => [
                ['title' => 'Accueil', 'href' => route('home')],
                ['title' => "Membres d'honneur", 'href' => route('honorary-members')],
            ],
        ]);
    }
}
