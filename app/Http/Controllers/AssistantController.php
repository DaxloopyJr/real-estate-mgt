<?php

namespace App\Http\Controllers;

use App\Services\TenantAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function index(): View
    {
        return view('assistant.index', ['history' => session('assistant_history', [])]);
    }

    public function respond(Request $request, TenantAssistant $assistant): JsonResponse
    {
        abort_unless(Auth::user()->role === 'tenant', 403);
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);
        $result = $assistant->answer(Auth::user(), $data['message']);
        $history = session('assistant_history', []);
        $history[] = ['user' => $data['message'], 'assistant' => $result['answer'], 'mode' => $result['mode']];
        session(['assistant_history' => array_slice($history, -10)]);

        return response()->json($result);
    }
}
