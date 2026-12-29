<?php

namespace Modules\Comunicacao\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventSettingsController extends Controller
{
    public function index(): JsonResponse
    {
        $types = DB::table('event_types')->whereNotNull('code')->orderBy('code')->get();
        foreach ($types as $type) {
            $type->variables = $this->variables($type->code);
            $type->enabled = (bool) $type->enabled;
            $type->push = (bool) $type->push;
        }

        return response()->json(['data' => $types]);
    }

    public function update(Request $request, string $code): JsonResponse
    {
        $type = DB::table('event_types')->where('code', $code)->firstOrFail();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'push' => ['required', 'boolean'],
            'title_template' => ['required', 'string', 'max:140'],
            'body_template' => ['required', 'string', 'max:3000'],
        ]);
        foreach (['title_template', 'body_template'] as $field) {
            if (strpbrk(str_replace($this->variables($code), '', $data[$field]), '{}') !== false) {
                throw ValidationException::withMessages([$field => 'Use apenas as variáveis disponíveis para este evento.']);
            }
        }
        DB::table('event_types')->where('id', $type->id)->update($data);

        return response()->json(['data' => ['code' => $code, ...$data]]);
    }

    /** @return list<string> */
    private function variables(string $code): array
    {
        return match ($code) {
            'system.update_available' => ['{versao}'],
            'dashboards.indicators_ready', 'dashboards.indicators_corrected' => ['{competencia}', '{dashboard}', '{revisao}'],
        };
    }
}
