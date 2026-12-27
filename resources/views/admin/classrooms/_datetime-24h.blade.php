@php
    $fieldName = (string) ($name ?? 'scheduled_start');
    $idBase = (string) ($idPrefix ?? $fieldName);
    $isRequired = ! empty($required);
    $hasError = ! empty($hasError);
    $errId = is_string($errorId ?? null) ? $errorId : '';
    $dateAriaLabel = (string) ($dateAria ?? 'Ngày');
    $timeAriaLabel = (string) ($timeAria ?? 'Giờ (24h)');
    $placeholderTime = (string) ($timePlaceholder ?? '19:30');

    $dateKey = $fieldName.'_date';
    $timeKey = $fieldName.'_time';
    $hasOldSplit = session()->hasOldInput($dateKey) || session()->hasOldInput($timeKey);

    $dateVal = '';
    $timeVal = '';

    if ($hasOldSplit) {
        $dateVal = trim((string) (old($dateKey) ?? ''));
        $timeVal = trim((string) (old($timeKey) ?? ''));
    } else {
        $rawValue = old($fieldName, $value ?? '');
        if ($rawValue instanceof \Carbon\CarbonInterface) {
            $dateVal = $rawValue->format('Y-m-d');
            $timeVal = $rawValue->format('H:i');
        } else {
            $rawStr = trim((string) $rawValue);
            if ($rawStr !== '' && $rawStr !== '__invalid_datetime__') {
                $ts = strtotime($rawStr);
                if ($ts !== false) {
                    $dateVal = date('Y-m-d', $ts);
                    $timeVal = date('H:i', $ts);
                }
            }
        }
    }

    $combinedVal = ($dateVal !== '' && $timeVal !== '') ? ($dateVal.'T'.$timeVal) : '';
@endphp

<div class="cr-dt-group{{ $hasError ? ' is-invalid' : '' }}" data-cr-datetime="{{ $fieldName }}">
    <input type="hidden" id="{{ $idBase }}" name="{{ $fieldName }}" value="{{ $combinedVal }}" data-cr-dt-value>
    <input
        type="date"
        id="{{ $idBase }}-date"
        name="{{ $dateKey }}"
        value="{{ $dateVal }}"
        class="cr-dt-date{{ $hasError ? ' is-invalid' : '' }}"
        aria-label="{{ $dateAriaLabel }}"
        data-cr-dt-date
        @if ($isRequired) required @endif
        @if ($hasError && $errId !== '') aria-invalid="true" aria-describedby="{{ $errId }}" @endif
    >
    <div class="cr-dt-time-wrap">
        <input
            type="text"
            id="{{ $idBase }}-time"
            name="{{ $timeKey }}"
            value="{{ $timeVal }}"
            placeholder="{{ $placeholderTime }}"
            inputmode="numeric"
            maxlength="5"
            autocomplete="off"
            list="cr-time-24h-list"
            class="cr-dt-time{{ $hasError ? ' is-invalid' : '' }}"
            aria-label="{{ $timeAriaLabel }}"
            data-cr-dt-time
            @if ($isRequired) required @endif
            @if ($hasError && $errId !== '') aria-invalid="true" aria-describedby="{{ $errId }}" @endif
        >
        <span class="cr-dt-badge" aria-hidden="true">24h</span>
    </div>
</div>

@once
    <datalist id="cr-time-24h-list">
        @for ($h = 0; $h < 24; $h++)
            <option value="{{ sprintf('%02d:00', $h) }}"></option>
            <option value="{{ sprintf('%02d:30', $h) }}"></option>
        @endfor
    </datalist>
@endonce
