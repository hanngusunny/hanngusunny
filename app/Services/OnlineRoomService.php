<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\OnlineRoom;

class OnlineRoomService
{
    public function isExpiredQuickRoom(?OnlineRoom $room): bool
    {
        if ($room === null || ! $room->is_quick) {
            return false;
        }

        return (string) $room->status === 'ended'
            || ($room->scheduled_end !== null && $room->scheduled_end->isPast());
    }

    public function ensure(Course $course): ?OnlineRoom
    {
        if ($course->online_room_id) {
            $room = OnlineRoom::query()->find($course->online_room_id);
            if ($room && ! $this->isExpiredQuickRoom($room)) {
                $this->syncSchedule($course->fresh(['sessions', 'room']) ?? $course);

                return $room->fresh();
            }

            if ($room && $this->isExpiredQuickRoom($room)) {
                if ((string) $room->status !== 'ended') {
                    $room->update(['status' => 'ended']);
                }

                $recovered = $this->findExistingRegularRoom($course);
                if ($recovered !== null) {
                    $course->update(['online_room_id' => $recovered->id]);
                    $course->setRelation('room', $recovered);
                    $this->syncSchedule($course->fresh(['sessions', 'room']) ?? $course);

                    return $recovered->fresh();
                }
            }
        }

        $room = OnlineRoom::query()->create([
            'title' => $course->title,
            'description' => (string) $course->description,
            'room_code' => 'pending',
            'host_id' => (int) $course->teacher_id,
            'scheduled_start' => null,
            'scheduled_end' => null,
            'status' => 'draft',
            'access_type' => 'students',
            'max_participants' => 50,
            'waiting_room' => false,
        ]);

        $room->update(['room_code' => OnlineRoom::generateRoomCode((int) $room->id)]);
        $course->update(['online_room_id' => $room->id]);
        $course->setRelation('room', $room);
        $this->syncSchedule($course->fresh(['sessions']) ?? $course);

        return $room->fresh();
    }

    private function findExistingRegularRoom(Course $course): ?OnlineRoom
    {
        $baseTitle = trim((string) $course->title);
        if ($baseTitle === '') {
            return null;
        }

        $attachedIds = Course::query()
            ->where('id', '!=', (int) $course->id)
            ->whereNotNull('online_room_id')
            ->pluck('online_room_id')
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $query = OnlineRoom::query()
            ->where('is_quick', false)
            ->where('status', '!=', 'cancelled')
            ->where('host_id', (int) $course->teacher_id)
            ->where(function ($inner) use ($baseTitle): void {
                $inner->where('title', $baseTitle)
                    ->orWhere('title', 'like', $baseTitle.' — %');
            })
            ->orderByDesc('id');

        if ($attachedIds !== []) {
            $query->whereNotIn('id', $attachedIds);
        }

        return $query->first();
    }

    public function syncSchedule(Course $course): void
    {
        $roomId = (int) $course->online_room_id;
        if ($roomId <= 0) {
            return;
        }

        $room = $course->relationLoaded('room') ? $course->room : OnlineRoom::query()->find($roomId);
        if (! $room) {
            return;
        }

        if ($room->is_quick) {
            if ($room->scheduled_end !== null && $room->scheduled_end->isPast() && $room->status !== 'ended') {
                $room->update(['status' => 'ended']);
            }

            return;
        }

        $sessions = ($course->relationLoaded('sessions') ? $course->sessions : $course->sessions()->get())
            ->filter(fn (CourseSession $session) => $session->isTimed())
            ->values();

        $now = time();
        $liveSession = null;
        $nextSession = null;
        $nextStart = PHP_INT_MAX;

        foreach ($sessions as $session) {
            $window = $session->window();
            if ($now >= $window['early'] && $now <= $window['end']) {
                $liveSession = $session;
                break;
            }
            if ($now < $window['early'] && $window['start'] < $nextStart) {
                $nextStart = $window['start'];
                $nextSession = $session;
            }
        }

        $target = $liveSession ?? $nextSession;
        $hostId = (int) $course->teacher_id;
        $baseTitle = $course->title;

        if ($target === null) {
            $room->update([
                'title' => $baseTitle,
                'description' => (string) $course->description,
                'host_id' => $hostId,
                'status' => $sessions->isNotEmpty() ? 'ended' : 'draft',
            ]);

            return;
        }

        $window = $target->window();
        $sessionTitle = trim((string) $target->title);
        $roomTitle = $sessionTitle !== '' ? $baseTitle.' — '.$sessionTitle : $baseTitle;

        $room->update([
            'title' => $roomTitle,
            'description' => (string) ($target->description ?: $course->description),
            'host_id' => $hostId,
            'scheduled_start' => date('Y-m-d H:i:s', $window['start']),
            'scheduled_end' => date('Y-m-d H:i:s', $window['end']),
            'status' => $liveSession !== null ? 'live' : 'scheduled',
        ]);
    }

    public function deleteIfUnused(?int $roomId): void
    {
        if (! $roomId) {
            return;
        }

        if (Course::query()->where('online_room_id', $roomId)->exists()) {
            return;
        }

        OnlineRoom::query()->whereKey($roomId)->delete();
    }
}
