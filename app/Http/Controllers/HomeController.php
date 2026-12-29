<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Post;
use Inertia\Response;

class HomeController extends Controller
{
    private const POST_LIMIT = 6;

    public function index(): Response
    {
        $events = Event::with('location')->where('start_datetime', '>=', now())->orderBy('start_datetime')->take(3)->get();
        $posts = Post::published()
            ->orderBy('publish_at', 'desc')
            ->take(self::POST_LIMIT)
            ->get();
        $nextShootingEvent = Event::whereLike('title', '%Tir militaire%', false)
            ->where('start_datetime', '>=', now())
            ->orderBy('start_datetime')
            ->first();

        return $this->renderInertia('Home', [
            'events' => $events,
            'posts' => $posts,
            'nextShootingEvent' => $nextShootingEvent,
            'og' => [
                'title' => 'Société de tir de Lavigny',
                'description' => 'Société de tir de Lavigny : découvrez le tir sportif à 300 m et 10 m, nos initiations, nos activités et comment rejoindre notre société.',
                'image' => asset('/images/og-front-drone.webp'),
                'type' => 'website',
            ],
        ]);
    }
}
