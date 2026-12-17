@extends('layouts.default')

@section('title')
    审批 - {{ $title }}
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>审批中心</h2>
        <ul class="nav nav-pills" style="margin-bottom: 15px;">
            @can('create', \App\Models\Asset::class)
                <li><a href="{{ route('approvals.assets') }}">资产</a></li>
            @endcan
            @can('create', \App\Models\Accessory::class)
                <li{{ $title === '配件' ? ' class="active"' : '' }}><a href="{{ route('approvals.accessories') }}">配件</a></li>
            @endcan
            @can('create', \App\Models\Consumable::class)
                <li{{ $title === '耗材' ? ' class="active"' : '' }}><a href="{{ route('approvals.consumables') }}">耗材</a></li>
            @endcan
            @can('create', \App\Models\Component::class)
                <li{{ $title === '组件' ? ' class="active"' : '' }}><a href="{{ route('approvals.components') }}">组件</a></li>
            @endcan
        </ul>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">{{ $title }}审批</h3>
            </div>
            <div class="box-body">
                <p class="text-muted" style="margin: 0;">
                    {{ $title }}申请表单尚未定义，暂无可处理待办。<br>
                    该分类的申请表单与审批动作将在表单字段确认后接入本页。
                </p>
            </div>
        </div>
    </div>
</div>
@stop
