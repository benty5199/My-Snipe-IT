@extends('layouts.default')

@section('title')
    {{ $title }}
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>{{ $title }}</h2>
            <div class="box box-default">
                <div class="box-body" style="padding: 40px 15px; text-align: center;">
                    <p class="text-muted" style="font-size: 16px;">{{ $description }}</p>
                </div>
            </div>
        </div>
    </div>
@stop
