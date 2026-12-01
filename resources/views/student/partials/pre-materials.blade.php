@php
    use App\Support\HtmlContent;
    use App\Support\MediaUrl;
    use App\Support\VideoEmbed;

    $hasMaterials = HtmlContent::has($session['pre_session_materials'] ?? '');
    $hasVideoContent = HtmlContent::has($session['pre_session_video_content'] ?? '');
    $rawPreVideos = trim((string) ($session['pre_session_videos'] ?? ''));

    $structuredPreVideos = [];
    $hasPreVideosHtml = false;
    if ($rawPreVideos !== '' && $rawPreVideos !== '[]') {
        if (str_starts_with($rawPreVideos, '[')) {
            $decoded = json_decode($rawPreVideos, true);
            if (is_array($decoded)) {
                foreach (array_values(array_filter($decoded, 'is_array')) as $idx => $item) {
                    if (array_key_exists('visible', $item) && ! $item['visible']) {
                        continue;
                    }
                    $url = trim((string) ($item['video_url'] ?? $item['url'] ?? ''));
                    if ($url === '') {
                        continue;
                    }
                    $playUrl = str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
                        ? $url
                        : MediaUrl::to($url);
                    $cat = (($item['category'] ?? 'vocab') === 'grammar') ? 'grammar' : 'vocab';
                    $structuredPreVideos[] = [
                        'category' => $cat,
                        'order_label' => trim((string) ($item['order_label'] ?? (string) ($idx + 1))),
                        'title' => trim((string) ($item['title'] ?? 'Video bài giảng')),
                        'play_url' => $playUrl,
                        'embed' => VideoEmbed::parse($playUrl),
                    ];
                }
            }
        } else {
            $hasPreVideosHtml = HtmlContent::has($rawPreVideos);
        }
    }

    $vocabVideos = array_values(array_filter($structuredPreVideos, static fn (array $v): bool => $v['category'] === 'vocab'));
    $grammarVideos = array_values(array_filter($structuredPreVideos, static fn (array $v): bool => $v['category'] === 'grammar'));
    $hasStructuredVideos = $structuredPreVideos !== [];

    $preVideo = VideoEmbed::parse($session['pre_session_video_url'] ?? '');
    $isFigmaCourse = ! empty($figmaCourse);
    $hasAnyPreContent = $hasMaterials || $hasVideoContent || $hasPreVideosHtml || $hasStructuredVideos || $preVideo;
@endphp

@if (! $isFigmaCourse)
    @if ($hasAnyPreContent)
        <article class="sw-card" id="session-pre-materials">
            <h3>Tài liệu chuẩn bị</h3>
            @if ($hasMaterials)
                <div class="sw-rich">{!! HtmlContent::render($session['pre_session_materials']) !!}</div>
            @endif
            @if ($hasVideoContent)
                <div class="sw-rich">{!! HtmlContent::render($session['pre_session_video_content']) !!}</div>
            @endif
            @if ($hasPreVideosHtml)
                <div class="sw-rich">{!! HtmlContent::render($session['pre_session_videos']) !!}</div>
            @endif
            @foreach ($structuredPreVideos as $sv)
                <div class="mt-3">
                    <p class="font-semibold">{{ $sv['order_label'] }} · {{ $sv['title'] }}</p>
                    @if ($sv['embed'] && in_array($sv['embed']['type'], ['youtube', 'vimeo', 'drive'], true))
                        <div class="sw-video">
                            <iframe src="{{ $sv['embed']['src'] }}" title="{{ $sv['title'] }}" allowfullscreen loading="lazy"></iframe>
                        </div>
                    @elseif ($sv['embed'] && $sv['embed']['type'] === 'file')
                        <video controls preload="metadata" style="width:100%;border-radius:12px;" src="{{ $sv['embed']['src'] }}"></video>
                    @else
                        <p><a class="op-btn" href="{{ $sv['play_url'] }}" target="_blank" rel="noopener">Mở video</a></p>
                    @endif
                </div>
            @endforeach
            @if ($preVideo && in_array($preVideo['type'], ['youtube', 'vimeo', 'drive'], true))
                <div class="sw-video">
                    <iframe src="{{ $preVideo['src'] }}" title="Video trước buổi" allowfullscreen></iframe>
                </div>
            @elseif ($preVideo && $preVideo['type'] === 'file')
                <video controls preload="metadata" style="width:100%;border-radius:12px;" src="{{ $preVideo['src'] }}"></video>
            @elseif ($preVideo)
                <p><a class="op-btn" href="{{ $preVideo['src'] }}" target="_blank" rel="noopener">Mở video chuẩn bị</a></p>
            @endif
        </article>
    @else
        <article class="sw-card">
            <h3>Tài liệu chuẩn bị</h3>
            <p class="text-sm text-slate-500">Chưa có tài liệu trước buổi.</p>
        </article>
    @endif
@else
    <div class="sn-pre-materials-stage" id="session-pre-materials" data-sn-pre-materials>
        @if ($hasAnyPreContent)
            @if ($hasStructuredVideos)
                @foreach ([
                    ['num' => '1', 'label' => 'Từ vựng', 'items' => $vocabVideos],
                    ['num' => '2', 'label' => 'Ngữ pháp', 'items' => $grammarVideos],
                ] as $groupSec)
                    @if ($groupSec['items'] !== [])
                        <div class="sn-material-group">
                            <div class="sn-material-group-head">
                                <span class="sn-material-num">{{ $groupSec['num'] }}</span>
                                <h3 class="sn-material-group-title">{{ $groupSec['label'] }}</h3>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:14px;">
                                @foreach ($groupSec['items'] as $sv)
                                    <div>
                                        <p style="margin:0 0 8px;font-weight:700;font-size:15px;color:#171C22;">
                                            {{ $sv['order_label'] }} · {{ $sv['title'] }}
                                        </p>
                                        @if ($sv['embed'] && in_array($sv['embed']['type'], ['youtube', 'vimeo', 'drive'], true))
                                            <div class="sn-video-frame">
                                                <iframe src="{{ $sv['embed']['src'] }}" title="{{ $sv['title'] }}" allowfullscreen loading="lazy"></iframe>
                                            </div>
                                        @elseif ($sv['embed'] && $sv['embed']['type'] === 'file')
                                            <div class="sn-video-frame">
                                                <video controls preload="metadata" style="width:100%;height:100%;border-radius:12px;background:#000;" src="{{ $sv['embed']['src'] }}"></video>
                                            </div>
                                        @else
                                            <div class="sn-video-external-box">
                                                <a class="sn-course-btn sn-course-btn--primary" href="{{ $sv['play_url'] }}" target="_blank" rel="noopener">
                                                    <span>Mở video</span>
                                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif

            @if ($hasMaterials || $hasVideoContent || $hasPreVideosHtml)
                <div class="sn-materials-source" data-sn-materials-source>
                    @if ($hasMaterials)
                        <div class="sn-materials-raw sw-rich">{!! HtmlContent::render($session['pre_session_materials']) !!}</div>
                    @endif
                    @if ($hasVideoContent)
                        <div class="sn-materials-raw sw-rich">{!! HtmlContent::render($session['pre_session_video_content']) !!}</div>
                    @endif
                    @if ($hasPreVideosHtml)
                        <div class="sn-materials-raw sw-rich">{!! HtmlContent::render($session['pre_session_videos']) !!}</div>
                    @endif
                </div>
            @endif

            @if ($preVideo && in_array($preVideo['type'], ['youtube', 'vimeo', 'drive'], true))
                <div class="sn-material-group" id="session-pre-video-embed">
                    <div class="sn-material-group-head">
                        <span class="sn-material-num"><i class="fa-solid fa-play"></i></span>
                        <h3 class="sn-material-group-title">Video chuẩn bị</h3>
                    </div>
                    <div class="sn-video-frame">
                        <iframe src="{{ $preVideo['src'] }}" title="Video trước buổi" allowfullscreen loading="lazy"></iframe>
                    </div>
                </div>
            @elseif ($preVideo && $preVideo['type'] === 'file')
                <div class="sn-material-group" id="session-pre-video-embed">
                    <div class="sn-material-group-head">
                        <span class="sn-material-num"><i class="fa-solid fa-play"></i></span>
                        <h3 class="sn-material-group-title">Video chuẩn bị</h3>
                    </div>
                    <div class="sn-video-frame">
                        <video controls preload="metadata" style="width:100%;height:100%;border-radius:12px;background:#000;" src="{{ $preVideo['src'] }}"></video>
                    </div>
                </div>
            @elseif ($preVideo)
                <div class="sn-material-group" id="session-pre-video-link">
                    <div class="sn-material-group-head">
                        <span class="sn-material-num"><i class="fa-solid fa-play"></i></span>
                        <h3 class="sn-material-group-title">Video chuẩn bị</h3>
                    </div>
                    <div class="sn-video-external-box">
                        <a class="sn-course-btn sn-course-btn--primary" href="{{ $preVideo['src'] }}" target="_blank" rel="noopener">
                            <span>Mở video chuẩn bị</span>
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            @endif
        @else
            <div class="sn-course-empty">
                <span class="sn-course-empty-ico"><i class="fa-solid fa-book-open"></i></span>
                <p class="sn-course-empty-title">Chưa có tài liệu chuẩn bị cho buổi học này.</p>
            </div>
        @endif
    </div>
@endif
