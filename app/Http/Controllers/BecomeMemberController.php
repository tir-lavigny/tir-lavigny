<?php

namespace App\Http\Controllers;

use Inertia\Response;

class BecomeMemberController extends Controller
{
    public function __invoke(): Response
    {
        return $this->renderInertia('BecomeMember', [
            'og' => [
                'title' => 'Devenir membre'.config('seo.separator').config('seo.title'),
                'description' => 'Vous souhaitez pratiquer le tir sportif dans la région de Morges ? Découvrez comment rejoindre la Société de tir de Lavigny et participer à ses activités.',
                'image' => asset('/images/og-front-drone.webp'),
                'type' => 'website',
            ],
            'breadcrumbs' => [
                ['title' => 'Accueil', 'href' => route('home')],
                ['title' => 'Devenir membre', 'href' => route('become-member')],
            ],
        ]);
    }
}
