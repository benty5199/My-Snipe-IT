@extends('layouts.default')

@section('title')
    配件领用记录
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <h2>配件领用记录</h2>
        </div>
    </div>

    @if ($filteredAccessory)
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-info" style="margin-bottom: 15px;">
                    当前按配件筛选：<strong>{{ $filteredAccessory->name }}</strong>
                    <a href="{{ route('accessories.records') }}" class="alert-link" style="margin-left: 10px;">清除筛选</a>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-md-12">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">领用 / 归还记录（{{ $records->total() }}）</h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    @if ($records->isEmpty())
                        <p class="text-muted" style="padding: 15px;">暂无配件领用记录。</p>
                    @else
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>配件名称</th>
                                    <th>类别</th>
                                    <th>领用人 / 目标</th>
                                    <th>动作</th>
                                    <th>操作人</th>
                                    <th>备注</th>
                                    <th>时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($records as $r)
                                    @php($actionLabel = ['checkout' => '领用', 'checkin' => '归还'][$r->action_type] ?? $r->action_type)
                                    @php($actionColor = $r->action_type === 'checkout' ? 'success' : 'default')
                                    <tr>
                                        <td>{{ optional($r->item)->name ?: '-' }}</td>
                                        <td>{{ optional(optional($r->item)->category)->name ?: '-' }}</td>
                                        <td>
                                            {{ optional($r->target)->name ?: '-' }}
                                            <br><small class="text-muted">{{ $r->target_type ? class_basename($r->target_type) : '-' }}</small>
                                        </td>
                                        <td><span class="label label-{{ $actionColor }}">{{ $actionLabel }}</span></td>
                                        <td>{{ optional($r->adminuser)->full_name ?: optional($r->adminuser)->username ?: '-' }}</td>
                                        <td>{{ $r->note ?: '-' }}</td>
                                        <td>{{ optional($r->created_at)->toDateTimeString() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
                @if (! $records->isEmpty())
                    <div class="box-footer">
                        {{ $records->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@stop
