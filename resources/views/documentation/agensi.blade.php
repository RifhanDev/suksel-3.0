@extends(Auth::check() && !Auth::user()->hasRole('Vendor') ? 'layouts.v3.master' : 'layouts.modernLanding')

@section('styles')
    {{-- Company layout lacks these components --}}
    @if (!Auth::check() || Auth::user()->hasRole('Vendor'))
        <link href="{{ asset('css/components/button-components.css') }}" rel="stylesheet">
        <link href="{{ asset('css/components/content-card.css') }}" rel="stylesheet">
    @endif
    <style>
        .panduan-header {
            background: linear-gradient(135deg, #c41e3a 0%, #9b1830 100%);
            border-bottom: 0;
            padding: 1.15rem 1.5rem;
        }

        .panduan-header .content-card-icon {
            background: rgba(255, 255, 255, 0.14);
            border-color: rgba(255, 255, 255, 0.24);
            color: #fff;
        }

        .panduan-head-title {
            margin: 0;
            font-size: 0.95rem;
            font-weight: 700;
            color: #fff;
            letter-spacing: -0.2px;
        }

        .panduan-head-sub {
            margin: 2px 0 0;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.85);
        }

        .panduan-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .panduan-item {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 18px 24px;
            border-top: 1px solid #f1f5f9;
            transition: background-color 0.18s ease;
        }

        .panduan-item:first-child {
            border-top: 0;
        }

        .panduan-item:hover {
            background-color: #f8fafc;
        }

        .panduan-doc {
            flex-shrink: 0;
            display: block;
            filter: drop-shadow(0 2px 3px rgba(15, 23, 42, 0.08));
        }

        .panduan-info {
            flex: 1;
            min-width: 0;
        }

        .panduan-title {
            margin: 0;
            font-size: 0.93rem;
            font-weight: 700;
            color: #1e293b;
            letter-spacing: -0.15px;
            transition: color 0.18s ease;
        }

        .panduan-item:hover .panduan-title {
            color: #c41e3a;
        }

        .panduan-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 4px 10px;
            margin-top: 4px;
            font-size: 0.78rem;
            color: #64748b;
            font-variant-numeric: tabular-nums;
        }

        .panduan-meta span + span::before {
            content: "";
            display: inline-block;
            width: 1px;
            height: 10px;
            margin-right: 10px;
            background: #cbd5e1;
            vertical-align: -1px;
        }

        .panduan-actions {
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }

        .panduan-actions .btn-action {
            padding: 8px 14px;
        }

        .panduan-actions .panduan-download {
            padding: 8px 10px;
        }

        .panduan-actions .btn-action:focus-visible {
            outline: 2px solid rgba(196, 30, 58, 0.45);
            outline-offset: 2px;
        }

        @media (max-width: 575.98px) {
            .panduan-item {
                flex-wrap: wrap;
                padding: 16px;
            }

            .panduan-actions {
                width: 100%;
                padding-left: 58px;
            }
        }
    </style>
@endsection

@section('content')
    <!-- HEADER -->
    <div class="mb-4">
        <h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">Panduan Pengguna</h3>
        <p class="text-muted small m-0">Manual pengguna sistem mengikut modul.</p>
    </div>

    <div class="content-card">
        <div class="content-card-header panduan-header">
            <div class="d-flex align-items-center gap-3">
                <div class="content-card-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 19a9 9 0 0 1 9 0a9 9 0 0 1 9 0" />
                        <path d="M3 6a9 9 0 0 1 9 0a9 9 0 0 1 9 0" />
                        <path d="M3 6v13" />
                        <path d="M12 6v13" />
                        <path d="M21 6v13" />
                    </svg>
                </div>
                <div>
                    <h3 class="panduan-head-title">Manual Pengguna Mengikut Modul</h3>
                    <p class="panduan-head-sub">{{ count($manuals) }} manual dalam format PDF. Buka untuk membaca, atau muat turun salinan.</p>
                </div>
            </div>
        </div>

        <ul class="panduan-list">
            @foreach ($manuals as $manual)
                @php
                    $url = asset('docs/panduan/' . $manual['file']);
                    $size = number_format(filesize(public_path('docs/panduan/' . $manual['file'])) / 1048576, 1);
                    $downloadName = 'Manual Pengguna - ' . $manual['title'] . ($manual['version'] ? ' V' . $manual['version'] : '') . '.pdf';
                @endphp
                <li class="panduan-item">
                    <svg class="panduan-doc" xmlns="http://www.w3.org/2000/svg" width="40" height="48" viewBox="0 0 40 48"
                        aria-hidden="true">
                        <path d="M9 1.5h17.5l10 10V43.5a3 3 0 0 1 -3 3H9a3 3 0 0 1 -3 -3V4.5a3 3 0 0 1 3 -3z" fill="#fff"
                            stroke="#d5dbe3" stroke-width="1.5" />
                        <path d="M26.5 1.5v7a3 3 0 0 0 3 3h7" fill="#f1f5f9" stroke="#d5dbe3" stroke-width="1.5"
                            stroke-linejoin="round" />
                        <path d="M12 17h13M12 21.5h17" stroke="#e2e8f0" stroke-width="1.5" stroke-linecap="round" />
                        <rect x="1" y="27" width="27" height="13" rx="3" fill="#c41e3a" />
                        <text x="14.5" y="36.4" text-anchor="middle" font-size="8.5" font-weight="700" fill="#fff"
                            letter-spacing="0.5" font-family="inherit">PDF</text>
                    </svg>

                    <div class="panduan-info">
                        <p class="panduan-title">{{ $manual['title'] }}</p>
                        <div class="panduan-meta">
                            @if ($manual['version'])
                                <span>Versi {{ $manual['version'] }}</span>
                            @endif
                            <span>{{ $size }} MB</span>
                        </div>
                    </div>

                    <div class="panduan-actions">
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="btn-action btn-action-slate">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 6h-6a2 2 0 0 0 -2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-6" />
                                <path d="M11 13l9 -9" />
                                <path d="M15 4h5v5" />
                            </svg>
                            Buka
                        </a>
                        <a href="{{ $url }}" download="{{ $downloadName }}" class="btn-action btn-action-slate panduan-download"
                            title="Muat turun" aria-label="Muat turun {{ $manual['title'] }}">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                                <path d="M7 11l5 5l5 -5" />
                                <path d="M12 4l0 12" />
                            </svg>
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
@endsection
