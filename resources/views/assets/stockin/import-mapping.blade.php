@extends('layouts.default')

@section('title')
    资产入库 - 字段映射
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>批量导入：字段映射</h2>
        <p class="text-muted">
            文件「{{ $fileName }}」已上传。请核对每一列对应的入库字段——带「必填」的字段必须映射，
            不需要导入的列选择「忽略此列」。确认后生成入库申请单，仍需审批通过才会生成资产。
        </p>
    </div>
</div>

@if (session('error'))
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ session('error') }}</div></div></div>
@endif

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">列映射（共 {{ count($headers) }} 列）</h3>
            </div>
            <form method="POST" action="{{ route('assets.stockin.import.store') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="file_name" value="{{ $fileName }}">
                <input type="hidden" name="note" value="{{ $note }}">
                <div class="box-body table-responsive no-padding">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th style="width: 25%;">CSV 列名</th>
                                <th style="width: 30%;">首行示例值</th>
                                <th style="width: 45%;">映射到入库字段</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($headers as $index => $header)
                                <tr>
                                    <td><strong>{{ $header }}</strong></td>
                                    <td class="text-muted">{{ array_values($previewRows[0] ?? [])[$index] ?? '' }}</td>
                                    <td>
                                        <select class="form-control" name="mapping[{{ $index }}]">
                                            @foreach ($fieldOptions as $value => $label)
                                                <option value="{{ $value }}" @selected(($mapping[$index] ?? '') === $value)>
                                                    {{ $label }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="box-footer">
                    <a href="{{ route('assets.stockin.import') }}" class="btn btn-default">重新上传</a>
                    <button type="submit" class="btn btn-warning pull-right">确认映射并提交入库申请</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if ($previewRows !== [])
    <div class="row">
        <div class="col-md-12">
            <div class="box box-default collapsed-box">
                <div class="box-header with-border">
                    <h3 class="box-title">数据预览（前 {{ count($previewRows) }} 行）</h3>
                    <div class="box-tools pull-right">
                        <button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-plus"></i></button>
                    </div>
                </div>
                <div class="box-body table-responsive no-padding" style="display: none;">
                    <table class="table table-condensed table-striped">
                        <thead>
                            <tr>
                                @foreach ($headers as $header)
                                    <th>{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($previewRows as $row)
                                <tr>
                                    @foreach (array_values($row) as $cell)
                                        <td>{{ $cell }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endif
@stop
