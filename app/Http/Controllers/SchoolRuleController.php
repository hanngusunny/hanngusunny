<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSchoolRuleRequest;
use App\Services\SchoolRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolRuleController extends Controller
{
    public function __construct(
        private SchoolRuleService $rules,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->rules->tablesReady()) {
            return redirect()->to($request->user()?->homePath() ?? route('dashboard'))
                ->with('error', 'Module nội quy chưa sẵn sàng.');
        }

        return view('school_rules.show', [
            'rules' => $this->rules->current(),
            'canEdit' => $this->rules->canEdit($request->user()),
            'preview' => false,
        ]);
    }

    public function edit(Request $request): View|RedirectResponse
    {
        if (! $this->rules->tablesReady()) {
            return redirect()->to($request->user()?->homePath() ?? route('dashboard'))
                ->with('error', 'Module nội quy chưa sẵn sàng.');
        }

        if (! $this->rules->canEdit($request->user())) {
            return redirect()->route('school-rules.show');
        }

        return view('school_rules.edit', [
            'rules' => $this->rules->current(),
        ]);
    }

    public function update(UpdateSchoolRuleRequest $request): RedirectResponse
    {
        try {
            $this->rules->save(
                (string) $request->validated('title'),
                (string) $request->validated('content'),
                $request->user()
            );
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Không thể lưu nội quy do mất kết nối. Kiểm tra mạng rồi bấm "Lưu thay đổi" lại.');
        }

        return redirect()->route('school-rules.show')->with('success', 'Đã lưu nội quy.');
    }

    public function preview(Request $request): View|RedirectResponse
    {
        if (! $this->rules->canEdit($request->user())) {
            return redirect()->route('school-rules.show');
        }

        return view('school_rules.show', [
            'rules' => $this->rules->current(),
            'canEdit' => true,
            'preview' => true,
        ]);
    }
}
