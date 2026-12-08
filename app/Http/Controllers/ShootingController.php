<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Response;

class ShootingController extends Controller
{
    /** @return Collection<int, Event> */
    private function getShootingEvents(string $title): Collection
    {
        return Event::whereLike('title', '%'.$title.'%', false)
            ->where('start_datetime', '>=', now())
            ->with('location')
            ->orderBy('start_datetime', 'asc')
            ->get();
    }

    public function indexODS(): Response
    {
        $events = $this->getShootingEvents('Tir militaire');

        return $this->renderInertia('Shootings', [
            'events' => $events,
            'og' => [
                'title' => 'Tirs militaires'.config('seo.separator').config('seo.title'),
                'description' => 'Effectuez votre tir obligatoire à Lavigny. Retrouvez les informations pratiques, les dates, les horaires et les modalités.',
                'image' => asset('/images/tirMilitaire.webp'),
                'image_width' => 1200,
                'image_height' => 750,
                'type' => 'website',
            ],
            'breadcrumbs' => [
                ['title' => 'Accueil', 'href' => route('home')],
                ['title' => 'Tirs militaires', 'href' => route('shootings')],
            ],
        ]);
    }

    public function indexField(): Response
    {
        $events = $this->getShootingEvents('Tir fédéral en campagne');

        return $this->renderInertia('ShootingsField', [
            'events' => $events,
            'og' => [
                'title' => 'Tir fédéral en campagne'.config('seo.separator').config('seo.title'),
                'description' => 'Découvrez le tir fédéral en campagne avec la Société de tir de Lavigny. Retrouvez les informations sur la participation et l\'organisation.',
                'image' => asset('/images/tirCampagne.webp'),
                'image_width' => 1200,
                'image_height' => 750,
                'type' => 'website',
            ],
            'breadcrumbs' => [
                ['title' => 'Accueil', 'href' => route('home')],
                ['title' => 'Tir fédéral en campagne', 'href' => route('shootings.field')],
            ],
        ]);
    }
}
