@extends('layouts.default')

@section('title')
    资产入库 - 批量导入
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <h2>批量导入资产（CSV）</h2>
        <p class="text-muted">
            按模板整理 CSV 后上传，系统会识别表头并进入<strong>字段映射</strong>步骤，可手动调整每列对应的入库字段；
            确认后生成待审批的入库申请单，审批通过后才会批量生成正式资产。
        </p>
    </div>
</div>

@if (session('error'))
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ session('error') }}</div></div></div>
@endif
@if ($errors->any())
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ $errors->first() }}</div></div></div>
@endif

<div class="row">
    <div class="col-md-7">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">上传文件</h3>
            </div>
            <form method="POST" action="{{ route('assets.stockin.import.preview') }}"
                  class="form-horizontal" enctype="multipart/form-data">
                @csrf
                <div class="box-body">
                    <div class="form-group {{ $errors->has('file') ? 'has-error' : '' }}">
                        <label for="file" class="col-md-3 control-label">CSV 文件</label>
                        <div class="col-md-8">
                            <input type="file" name="file" id="file" accept=".csv,text/csv" required>
                            <p class="help-block">
                                仅支持 CSV（Excel 请「另存为 CSV UTF-8」），单次最多 500 行、5MB。
                                <a href="{{ route('assets.stockin.template') }}">下载模板</a>
                            </p>
                            <x-form.error name="file" />
                        </div>
                    </div>

                    <div class="form-group {{ $errors->has('note') ? 'has-error' : '' }}">
                        <label for="note" class="col-md-3 control-label">入库说明</label>
                        <div class="col-md-8">
                            <textarea class="form-control" name="note" id="note" rows="3">{{ old('note') }}</textarea>
                            <x-form.error name="note" />
                        </div>
                    </div>
                </div>
                <div class="box-footer">
                    <a href="{{ route('assets.stockin') }}" class="btn btn-default">返回</a>
                    <button type="submit" class="btn btn-warning pull-right">上传并映射字段</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-md-5">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">列格式说明</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table table-condensed">
                    <thead>
                        <tr><th>列名</th><th>必填</th><th>说明</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>资产号（必填）</td><td>是</td><td>全局唯一，不可与现有资产或待审批单据重复</td></tr>
                        <tr><td>序列号（必填）</td><td>是</td><td>全局唯一，文件内也不可重复</td></tr>
                        <tr><td>设备类型（必填）</td><td>是</td><td>按名称匹配资产分类，如「笔记本电脑」</td></tr>
                        <tr><td>型号（必填）</td><td>是</td><td>按型号名称匹配，且必须属于所选设备类型</td></tr>
                        <tr><td>状态（必填）</td><td>是</td><td>状态标签名称，如「可部署」「待定」「已归档」</td></tr>
                        <tr><td>领用人</td><td>否</td><td>登录用户名 / 姓名 / 邮箱；填写后审批通过自动签出给该用户</td></tr>
                        <tr><td>位置</td><td>否</td><td>资产当前位置，按位置名称匹配</td></tr>
                        <tr><td>资产名称</td><td>否</td><td>留空即可</td></tr>
                        <tr><td>所属公司</td><td>否</td><td>按公司名称匹配</td></tr>
                        <tr><td>默认位置</td><td>否</td><td>按位置名称匹配</td></tr>
                        <tr><td>可申领</td><td>否</td><td>是 / 否，留空为否</td></tr>
                        <tr><td>自带设备</td><td>否</td><td>是 / 否，留空为否</td></tr>
                        <tr><td>备注</td><td>否</td><td>自由文本</td></tr>
                        <tr><td>采购订单号</td><td>否</td><td>自由文本</td></tr>
                        <tr><td>采购日期</td><td>否</td><td>YYYY-MM-DD</td></tr>
                        <tr><td>采购成本</td><td>否</td><td>数字，可带 ¥ 与千分位</td></tr>
                        <tr><td>供应商</td><td>否</td><td>按名称匹配，不存在会报错</td></tr>
                        <tr><td>保修月数</td><td>否</td><td>整数，如 36</td></tr>
                        <tr><td>报废期限</td><td>否</td><td>YYYY-MM-DD</td></tr>
                        <tr><td>下次盘点日期</td><td>否</td><td>YYYY-MM-DD</td></tr>
                        <tr><td>预计归还日期</td><td>否</td><td>YYYY-MM-DD</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="box-footer">
                <p class="text-muted" style="margin: 0;">
                    任意一行校验失败时整份文件不会入库，请按提示修正后重新上传。<br>
                    所有可选列都可留空；资产图片与型号自定义字段不支持 CSV，请在入库后编辑资产补充。
                </p>
            </div>
        </div>
    </div>
</div>
@stop
