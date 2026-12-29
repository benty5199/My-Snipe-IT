@extends('layouts/basic')

{{-- Page title --}}
@section('title')
{{ trans('general.pure_app_user_title') }}
@parent
@stop

{{-- Page content --}}
@section('content')

<div class="row">
    <div class="col-md-8 col-md-offset-2">

        <div style="padding-top: 120px" class="text-center">
            <h2>
                {{ trans('general.pure_app_user_title') }}
            </h2>

            <p class="text-muted" style="margin: 24px 0 32px;">
                {{ trans('general.pure_app_user_message') }}
            </p>

            {{-- 登出在该版本仅支持 POST（GET /logout 会 405），必须用带 CSRF 的表单。 --}}
            <form method="POST" action="{{ url('logout') }}">
                @csrf
                <button type="submit" class="btn btn-primary btn-lg">
                    {{ trans('general.pure_app_user_logout') }}
                </button>
            </form>
        </div>

    </div>
</div>

@stop
