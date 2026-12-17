@extends('layouts/basic')

@section('content')
    <style>
        .app-download-wrap {
            max-width: 880px;
            margin: 32px auto;
            padding: 0 16px;
        }
        .app-download-header {
            text-align: center;
            margin-bottom: 28px;
        }
        .app-download-header .app-icon {
            font-size: 40px;
            color: var(--main-theme-color, #2E7D32);
            margin-bottom: 8px;
        }
        .app-download-header h2 {
            margin: 0 0 6px;
            font-weight: 600;
        }
        .app-download-header p {
            color: var(--main-text-color, #666);
            margin: 0;
        }
        .app-card {
            border: 1px solid #e6e6e6;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
            transition: transform .2s ease, box-shadow .2s ease;
            height: 100%;
            overflow: hidden;
        }
        .app-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.10);
        }
        .app-card__head {
            padding: 16px 20px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .app-card__head i {
            font-size: 20px;
            color: var(--main-theme-color, #2E7D32);
        }
        .app-card__head h4 {
            margin: 0;
            font-size: 17px;
            font-weight: 600;
        }
        .app-card__head small {
            display: block;
            color: #999;
            font-weight: 400;
            margin-top: 2px;
        }
        .app-card__body {
            padding: 22px 20px;
            text-align: center;
        }
        .app-version-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            background: #f1f8e9;
            color: #2E7D32;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 16px;
        }
        .app-qr {
            background: #fff;
            border: 1px solid #eee;
            border-radius: 10px;
            padding: 14px;
            display: inline-block;
            margin-bottom: 16px;
        }
        .app-qr svg {
            display: block;
            max-width: 100%;
            height: auto;
        }
        .app-qr-missing {
            width: 240px;
            height: 240px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #fafafa;
            border: 1px dashed #ccc;
            border-radius: 10px;
            color: #aaa;
            margin-bottom: 16px;
        }
        .app-download-btn {
            font-size: 16px;
            padding: 10px 0;
            border-radius: 8px;
        }
        .app-meta {
            margin-top: 12px;
            font-size: 12px;
            color: #999;
            word-break: break-all;
            line-height: 1.6;
        }
        .app-back {
            text-align: center;
            margin-top: 28px;
        }
    </style>

    <div class="app-download-wrap">
        <div class="app-download-header">
            <div class="app-icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></div>
            <h2>{{ trans('auth/general.app_download') }}</h2>
            <p>{{ trans('auth/general.app_download_subtitle') }}</p>
        </div>

        <div class="row">
            @foreach ($channels as $ch)
                <div class="col-md-6 col-sm-6" style="margin-bottom: 20px;">
                    <div class="app-card">
                        <div class="app-card__head">
                            <i class="fa-solid {{ $ch['channel'] === 'internal' ? 'fa-house-laptop' : 'fa-globe' }}" aria-hidden="true"></i>
                            <h4>
                                {{ trans('auth/general.android_app_download_'.$ch['channel']) }}
                                <small>{{ trans('auth/general.app_download_'.$ch['channel'].'_desc') }}</small>
                            </h4>
                        </div>
                        <div class="app-card__body">
                            @if ($ch['exists'])
                                <div class="app-version-badge">
                                    <i class="fa-solid fa-tag" aria-hidden="true"></i>
                                    {{ trans('auth/general.app_download_version') }} v{{ $version }}
                                </div>
                                <div class="app-qr">
                                    {!! $ch['qr_svg'] !!}
                                </div>
                                <a href="{{ $ch['url'] }}" class="btn btn-primary btn-block app-download-btn" download>
                                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                                    {{ trans('auth/general.app_download_btn') }}
                                </a>
                                <div class="app-meta">
                                    {{ trans('auth/general.app_download_file_size') }}：{{ $ch['size'] }}<br>
                                    {{ $ch['url'] }}
                                </div>
                            @else
                                <div class="app-version-badge">
                                    {{ trans('auth/general.app_download_version') }} v{{ $version }}
                                </div>
                                <div class="app-qr-missing">
                                    <span><i class="fa-solid fa-triangle-exclamation"></i> {{ trans('auth/general.app_download_not_available') }}</span>
                                </div>
                                <button class="btn btn-default btn-block app-download-btn" disabled>
                                    {{ trans('auth/general.app_download_not_available') }}
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="app-back">
            <a href="{{ url('/login') }}" class="btn btn-default">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                {{ trans('auth/general.app_download_back') }}
            </a>
        </div>
    </div>
@stop
