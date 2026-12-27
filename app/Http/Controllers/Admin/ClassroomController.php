<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveClassroomRequest;
use App\Models\OnlineRoom;
use App\Models\Course;
use App\Services\AdminClassroomService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ClassroomController extends Controller
{
    public function __construct(
        private AdminClassroomService $classrooms,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->classrooms->tablesReady()) {
            return redirect()->route('dashboard')->with('error', 'Phòng học Zoom chưa sẵn sàng.');
        }

        $rooms = $this->classrooms->rooms();
        $openRooms = $rooms->whereIn('status', ['live', 'scheduled']);

        return view('admin.classrooms.index', [
            'rooms' => $rooms,
            'statuses' => OnlineRoom::statusLabels(),
            'liveCount' => $rooms->where('status', 'live')->count(),
            'scheduledCount' => $rooms->where('status', 'scheduled')->count(),
            'onlineTotal' => (int) $rooms->sum('online_count'),
            'openRoomsCount' => $openRooms->count(),
            'openOnlineTotal' => (int) $openRooms->sum('online_count'),
            'tab' => $request->query('tab') === 'manage' ? 'manage' : 'open',
        ]);
    }

    public function quickCreate(): View
    {
        $courses = Course::query()
            ->with('teacher')
            ->withCount(['activeMembers as active_members_count'])
            ->where('status', Course::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->orderBy('title')
            ->get();

        return view('admin.classrooms.quick-create', compact('courses'));
    }

    public function quickStore(Request $request): RedirectResponse
    {
        $mergedDateTimes = SaveClassroomRequest::mergeDateTimeFields($request->all());
        if ($mergedDateTimes !== []) {
            $request->merge($mergedDateTimes);
        }

        $data = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scheduled_start' => ['required', 'date', 'after:now'],
            'scheduled_end' => ['required', 'date', 'after:scheduled_start'],
        ], [
            'course_id.required' => 'Vui lòng chọn lớp học.',
            'course_id.exists' => 'Lớp học đã chọn không hợp lệ.',
            'scheduled_start.required' => 'Vui lòng chọn thời gian bắt đầu.',
            'scheduled_start.date' => 'Thời gian bắt đầu không hợp lệ. Nhập đủ ngày và giờ theo định dạng 24 giờ (HH:mm).',
            'scheduled_start.after' => 'Thời gian bắt đầu phải sau hiện tại.',
            'scheduled_end.required' => 'Vui lòng chọn thời gian kết thúc.',
            'scheduled_end.date' => 'Thời gian kết thúc không hợp lệ. Nhập đủ ngày và giờ theo định dạng 24 giờ (HH:mm).',
            'scheduled_end.after' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
            'description.max' => 'Mô tả không được dài hơn 2.000 ký tự.',
        ]);

        $course = Course::query()
            ->where('status', Course::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->with('teacher')
            ->find($data['course_id']);

        if ($course === null || $course->teacher === null) {
            return back()->withInput()->withErrors(['course_id' => 'Lớp học không còn khả dụng.']);
        }

        $room = DB::transaction(function () use ($course, $data) {
            $room = $this->classrooms->create([
                'title' => $course->title.' · Họp nhanh',
                'description' => trim((string) ($data['description'] ?? '')),
                'host_id' => (int) $course->teacher_id,
                'scheduled_start' => date('Y-m-d H:i:s', strtotime($data['scheduled_start'])),
                'scheduled_end' => date('Y-m-d H:i:s', strtotime($data['scheduled_end'])),
                'status' => 'scheduled',
                'access_type' => 'students',
                'max_participants' => max(2, (int) $course->active_members_count + 1),
                'waiting_room' => false,
                'is_quick' => true,
                'room_password' => '',
                'presets' => [],
            ]);

            $course->forceFill(['online_room_id' => $room->id])->save();

            return $room;
        });

        return redirect()->route('admin.classrooms.index', ['tab' => 'manage'])
            ->with('success', 'Đã mở phòng họp nhanh')
            ->with('created_room_id', $room->id);
    }

    public function create(): View
    {
        return view('admin.classrooms.form', [
            'room' => null,
            'teachers' => $this->classrooms->hostOptions(),
            'statuses' => OnlineRoom::statusLabels(),
            'accessTypes' => OnlineRoom::accessTypeLabels(),
            'presetQuestions' => [],
        ]);
    }

    public function store(SaveClassroomRequest $request): RedirectResponse
    {
        $this->classrooms->create($this->payload($request));

        return redirect()->route('admin.classrooms.index')->with('success', 'Đã thêm phòng học.');
    }

    public function edit(int $id): View|RedirectResponse
    {
        $room = OnlineRoom::query()->with('courses')->find($id);

        if ($room === null) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Không tìm thấy phòng học.');
        }

        return view('admin.classrooms.form', [
            'room' => $room,
            'teachers' => $this->classrooms->hostOptions((int) $room->host_id),
            'statuses' => OnlineRoom::statusLabels(),
            'accessTypes' => OnlineRoom::accessTypeLabels(),
            'presetQuestions' => $this->classrooms->presets((int) $room->id),
        ]);
    }

    public function update(SaveClassroomRequest $request, int $id): RedirectResponse
    {
        $room = OnlineRoom::query()->find($id);

        if ($room === null) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Không tìm thấy phòng học.');
        }

        $this->classrooms->update($room, $this->payload($request));

        return redirect()->route('admin.classrooms.index', ['tab' => 'manage'])->with('success', 'Đã cập nhật phòng học.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $room = OnlineRoom::query()->find($id);

        if ($room === null) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Không tìm thấy phòng học.');
        }

        $title = $room->title;
        $this->classrooms->delete($room);

        return redirect()->route('admin.classrooms.index', ['tab' => 'manage'])
            ->with('success', 'Đã xóa phòng “'.$title.'”.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SaveClassroomRequest $request): array
    {
        $data = $request->validated();
        $data['scheduled_start'] = $this->normalizeDateTime($data['scheduled_start'] ?? null);
        $data['scheduled_end'] = $this->normalizeDateTime($data['scheduled_end'] ?? null);
        $data['room_password'] = trim((string) ($data['room_password'] ?? ''));
        if ($request->exists('waiting_room_present')) {
            $data['waiting_room'] = $request->boolean('waiting_room');
        }

        if ($request->exists('presets_present')) {
            $data['presets'] = is_array($request->input('presets')) ? $request->input('presets') : [];
        }

        return $data;
    }

    private function normalizeDateTime(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return null;
        }

        $ts = strtotime($value);

        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }
}
