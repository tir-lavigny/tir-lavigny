<?php

namespace App\Http\Controllers\BackOffice;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Traits\ConvertsLocalDatetimes;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller implements HasMiddleware
{
    use ConvertsLocalDatetimes;
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:create post', only: ['create', 'store']),
            new Middleware('permission:edit post', only: ['edit', 'update']),
            new Middleware('permission:delete post', only: ['destroy']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search', null);

        $query = Post::query();

        $this->whereAccentInsensitiveLike($query, ['title'], $search);

        $query->orderBy('publish_at', 'desc');

        $data = $this->paginateWithinRange($query, 5)->withQueryString();

        return Inertia::render('backOffice/Posts/Index', [
            'paginatedPosts' => $data,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('backOffice/Posts/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'publish_at' => 'required|date',
            'expire_at' => 'nullable|date|after:publish_at',
        ]);

        $post = new Post;
        $post->title = $request->input('title');
        $post->content = $request->input('content');
        $post->publish_at = $this->localToUtc($request->input('publish_at'));
        $post->expire_at = $this->localToUtc($request->input('expire_at'));
        $post->save();

        return redirect()->route('bo.posts.show', $post->public_id)->with('success', 'Communication créée.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $public_id): Response
    {
        $post = Post::where('public_id', $public_id)->firstOrFail();

        return Inertia::render('backOffice/Posts/Show', [
            'post' => $post,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $public_id): Response
    {
        $post = Post::where('public_id', $public_id)->firstOrFail();

        return Inertia::render('backOffice/Posts/Edit', [
            'post' => $post,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $public_id): RedirectResponse
    {
        $post = Post::where('public_id', $public_id)->firstOrFail();

        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'publish_at' => 'required|date',
            'expire_at' => 'nullable|date|after:publish_at',
        ]);

        $post->title = $request->input('title');
        $post->content = $request->input('content');
        $post->publish_at = $this->localToUtc($request->input('publish_at'));
        $post->expire_at = $this->localToUtc($request->input('expire_at'));

        try {
            $post->save();
        } catch (Exception $e) {
            report($e);

            Log::error('Post update failed', [
                'post_public_id' => $post->public_id,
                'exception' => $e,
            ]);

            return back()->with('error', 'Impossible de mettre à jour la communication. Veuillez réessayer plus tard.');
        }

        return redirect()->route('bo.posts.show', $post->public_id)->with('success', 'Communication mise à jour.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $public_id): RedirectResponse
    {
        $post = Post::where('public_id', $public_id)->firstOrFail();

        try {
            $post->delete();
        } catch (Exception $e) {
            report($e);

            Log::error('Post deletion failed', [
                'post_public_id' => $post->public_id,
                'exception' => $e,
            ]);

            return back()->with('error', 'Impossible de supprimer la communication. Veuillez réessayer plus tard.');
        }

        return $this->redirectToPreviousList('bo.posts.index')->with('success', 'Communication supprimée.');
    }
}
