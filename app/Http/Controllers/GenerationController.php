<?php

namespace App\Http\Controllers;

use App\Generations\CreateGeneration;
use App\Generations\InsufficientCredits;
use App\Generations\Quality;
use App\Generations\Size;
use App\Http\Requests\GenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Pixelforge\PixelforgeException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('generations/Index', [
            'generations' => GenerationResource::collection(
                $request->user()->generations()->latest('id')->paginate(12),
            ),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $retry = $request->query('from')
            ? $user->generations()->where('uuid', $request->query('from'))->first()
            : null;

        return Inertia::render('generations/Create', [
            'sizes' => array_map(fn (Size $size) => ['value' => $size->value, 'label' => $size->label()], Size::cases()),
            'qualities' => array_column(Quality::cases(), 'value'),
            'limits' => [
                'prompt' => GenerationRequest::MAX_PROMPT_LENGTH,
                'reference_images' => GenerationRequest::MAX_REFERENCE_IMAGES,
            ],
            'markupPercent' => config('billing.markup_percent'),
            'retry' => $retry?->only(['prompt', 'size', 'quality', 'reference_images']),
            'recent' => GenerationResource::collection($user->generations()->latest('id')->limit(6)->get()),
        ]);
    }

    public function store(GenerationRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        try {
            $createGeneration->handle(
                $request->user(),
                $request->prompt(),
                $request->size(),
                $request->quality(),
                $request->referenceImages(),
            );
        } catch (InsufficientCredits) {
            return back()->withErrors(['balance' => "You don't have enough credits for the most this generation could cost."]);
        } catch (PixelforgeException|ConnectionException) {
            return back()->withErrors(['prompt' => "We couldn't load Pixelforge's prices. Please try again in a moment."]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation queued.']);

        return to_route('generations.create');
    }
}
