@extends('layouts.default')

@section('title')
    单个资产入库
@stop

@section('content')
@php
    $isEdit = $stockInForm !== null;
    $selectedCategory = old('category_id', $stockInItem?->category_id);
    $selectedModel = old('model_id', $item->model_id);
    $selectedStatus = old('status_id', $item->status_id ?: $defaultStatusId);
@endphp

<div class="row">
    <div class="col-md-12">
        <h2>{{ $isEdit ? '编辑入库申请' : '单个资产入库' }}</h2>
        <p class="text-muted">
            资产号、序列号、设备类型、型号、状态为必填项，其余信息可点击「+」展开填写。
            提交后进入待审批状态，审批通过后才会生成正式资产。
        </p>
    </div>
</div>

@if ($errors->any())
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ $errors->first() }}</div></div></div>
@endif
@if (session('error'))
    <div class="row"><div class="col-md-12"><div class="alert alert-danger">{{ session('error') }}</div></div></div>
@endif

<div class="row">
    <div class="col-md-10 col-md-offset-1">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">资产信息</h3>
            </div>
            <form method="POST"
                  action="{{ $isEdit ? route('assets.stockin.update', $stockInForm) : route('assets.stockin.store') }}"
                  class="form-horizontal" enctype="multipart/form-data">
                @csrf
                @if ($isEdit)
                    @method('PUT')
                @endif
                <div class="box-body">

                    {{-- 必填：资产号 --}}
                    <div class="form-group {{ $errors->has('asset_tag') ? 'has-error' : '' }}">
                        <label for="asset_tag" class="col-md-3 control-label">资产号 <span class="text-danger">*</span></label>
                        <div class="col-md-7">
                            <input type="text" class="form-control" name="asset_tag" id="asset_tag"
                                   value="{{ old('asset_tag', $item->asset_tag) }}" required maxlength="191">
                            <x-form.error name="asset_tag" />
                        </div>
                    </div>

                    {{-- 必填：序列号 --}}
                    <div class="form-group {{ $errors->has('serial') ? 'has-error' : '' }}">
                        <label for="serial" class="col-md-3 control-label">序列号 <span class="text-danger">*</span></label>
                        <div class="col-md-7">
                            <input type="text" class="form-control" name="serial" id="serial"
                                   value="{{ old('serial', $item->serial) }}" required maxlength="191">
                            <x-form.error name="serial" />
                        </div>
                    </div>

                    {{-- 必填：设备类型（决定可选型号） --}}
                    <div class="form-group {{ $errors->has('category_id') ? 'has-error' : '' }}">
                        <label for="category_id" class="col-md-3 control-label">设备类型 <span class="text-danger">*</span></label>
                        <div class="col-md-7">
                            <select class="form-control" name="category_id" id="category_id" required>
                                <option value="">请选择设备类型</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((int) $selectedCategory === (int) $category->id)>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                            <x-form.error name="category_id" />
                        </div>
                        <div class="col-md-1 col-sm-1 text-left">
                            <a href="{{ route('modal.show', 'category') }}?category_type=asset" data-toggle="modal"
                               data-target="#createModal" data-select="category_id" class="btn btn-sm btn-primary">新建</a>
                        </div>
                    </div>

                    {{-- 必填：型号（随设备类型过滤） --}}
                    <div class="form-group {{ $errors->has('model_id') ? 'has-error' : '' }}">
                        <label for="model_select_id" class="col-md-3 control-label">型号 <span class="text-danger">*</span></label>
                        <div class="col-md-7">
                            <select class="form-control" name="model_id" id="model_select_id" required>
                                <option value="">请先选择设备类型</option>
                                @foreach ($models as $model)
                                    <option value="{{ $model->id }}" data-category="{{ $model->category_id }}"
                                            @selected((int) $selectedModel === (int) $model->id)>
                                        {{ $model->name }}
                                    </option>
                                @endforeach
                            </select>
                            <x-form.error name="model_id" />
                        </div>
                        <div class="col-md-1 col-sm-1 text-left">
                            <a href="{{ route('modal.show', 'model') }}" data-toggle="modal"
                               data-target="#createModal" data-select="model_select_id" class="btn btn-sm btn-primary">新建</a>
                        </div>
                    </div>

                    {{-- 必填：状态 --}}
                    <div class="form-group {{ $errors->has('status_id') ? 'has-error' : '' }}">
                        <label for="status_id" class="col-md-3 control-label">状态 <span class="text-danger">*</span></label>
                        <div class="col-md-7">
                            <select class="form-control status_id" name="status_id" id="status_id" required>
                                <option value="">请选择状态</option>
                                @foreach ($statuslabel_list as $id => $label)
                                    <option value="{{ $id }}" @selected((int) $selectedStatus === (int) $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="status_id" />
                        </div>
                    </div>

                    {{-- 折叠：其他可选信息 --}}
                    <div class="col-md-12 col-sm-12">
                        <fieldset name="optional-details">
                            <legend style="font-size: 15px; border-bottom: 1px solid #eee; padding-bottom: 6px;">
                                <a id="optional_info" style="cursor: pointer;">
                                    <i class="fa fa-caret-right fa-fw" id="optional_info_icon"></i>
                                    其他可选信息（点击展开）
                                </a>
                            </legend>
                            <div id="optional_details" style="display: none;">

                                <div class="form-group {{ $errors->has('name') ? 'has-error' : '' }}">
                                    <label for="name" class="col-md-3 control-label">资产名称</label>
                                    <div class="col-md-7">
                                        <input type="text" class="form-control" name="name" id="name"
                                               value="{{ old('name', $item->name) }}" maxlength="191">
                                        <x-form.error name="name" />
                                    </div>
                                </div>

                                @if ($snipeSettings->full_multiple_companies_support == '1')
                                    <div class="form-group {{ $errors->has('company_id') ? 'has-error' : '' }}">
                                        <label for="company_id" class="col-md-3 control-label">所属公司</label>
                                        <div class="col-md-7">
                                            <input type="number" class="form-control" name="company_id" id="company_id"
                                                   value="{{ old('company_id', $stockInForm?->company_id) }}" min="1">
                                            <x-form.error name="company_id" />
                                        </div>
                                    </div>
                                @endif

                                @include ('partials.forms.edit.location-select', [
                                    'translated_name' => '当前位置',
                                    'fieldname' => 'location_id',
                                ])

                                @include ('partials.forms.edit.location-select', [
                                    'translated_name' => '默认位置',
                                    'fieldname' => 'rtd_location_id',
                                ])

                                <div class="form-group">
                                    <div class="col-md-7 col-md-offset-3">
                                        <label style="font-weight: normal;">
                                            <input type="checkbox" name="requestable" value="1"
                                                   @checked(old('requestable', $item->requestable))> 允许被申领
                                        </label>
                                        &nbsp;&nbsp;
                                        <label style="font-weight: normal;">
                                            <input type="checkbox" name="byod" value="1"
                                                   @checked(old('byod', $item->byod))> 自带设备（BYOD）
                                        </label>
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('image') ? 'has-error' : '' }}">
                                    <label for="image" class="col-md-3 control-label">资产图片</label>
                                    <div class="col-md-7">
                                        <input type="file" name="image" id="image" accept="image/*">
                                        <p class="help-block">支持 jpg / png / gif / webp，最大 4MB。</p>
                                        <x-form.error name="image" />
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('notes') ? 'has-error' : '' }}">
                                    <label for="notes" class="col-md-3 control-label">备注</label>
                                    <div class="col-md-7">
                                        <textarea class="form-control" name="notes" id="notes" rows="3">{{ old('notes', $item->notes) }}</textarea>
                                        <x-form.error name="notes" />
                                    </div>
                                </div>

                                {{-- 型号字段集的自定义字段，选择型号后自动加载 --}}
                                <div id="custom_fields_content"></div>
                            </div>
                        </fieldset>
                    </div>

                    {{-- 折叠：采购与保修 --}}
                    <div class="col-md-12 col-sm-12">
                        <fieldset name="order-info">
                            <legend style="font-size: 15px; border-bottom: 1px solid #eee; padding-bottom: 6px;">
                                <a id="order_info" style="cursor: pointer;">
                                    <i class="fa fa-caret-right fa-fw" id="order_info_icon"></i>
                                    采购与保修（点击展开）
                                </a>
                            </legend>
                            <div id="order_details" style="display: none;">

                                <div class="form-group {{ $errors->has('order_number') ? 'has-error' : '' }}">
                                    <label for="order_number" class="col-md-3 control-label">采购订单号</label>
                                    <div class="col-md-7">
                                        <input type="text" class="form-control" name="order_number" id="order_number"
                                               value="{{ old('order_number', $item->order_number) }}" maxlength="191">
                                        <x-form.error name="order_number" />
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('purchase_date') ? 'has-error' : '' }}">
                                    <label for="purchase_date" class="col-md-3 control-label">采购日期</label>
                                    <div class="col-md-4">
                                        <input type="date" class="form-control" name="purchase_date" id="purchase_date"
                                               value="{{ old('purchase_date', $item->purchase_date ? $item->purchase_date->format('Y-m-d') : '') }}">
                                        <x-form.error name="purchase_date" />
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('purchase_cost') ? 'has-error' : '' }}">
                                    <label for="purchase_cost" class="col-md-3 control-label">采购成本</label>
                                    <div class="col-md-4">
                                        <input type="text" class="form-control" name="purchase_cost" id="purchase_cost"
                                               value="{{ old('purchase_cost', $item->purchase_cost) }}">
                                        <x-form.error name="purchase_cost" />
                                    </div>
                                </div>

                                @include ('partials.forms.edit.supplier-select', [
                                    'translated_name' => '供应商',
                                    'fieldname' => 'supplier_id',
                                ])

                                <div class="form-group {{ $errors->has('warranty_months') ? 'has-error' : '' }}">
                                    <label for="warranty_months" class="col-md-3 control-label">保修时长</label>
                                    <div class="col-md-4">
                                        <div class="input-group">
                                            <input type="number" class="form-control" name="warranty_months" id="warranty_months"
                                                   value="{{ old('warranty_months', $item->warranty_months) }}" min="0" max="999">
                                            <span class="input-group-addon">个月</span>
                                        </div>
                                        <x-form.error name="warranty_months" />
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('asset_eol_date') ? 'has-error' : '' }}">
                                    <label for="asset_eol_date" class="col-md-3 control-label">报废期限（EOL）</label>
                                    <div class="col-md-4">
                                        <input type="date" class="form-control" name="asset_eol_date" id="asset_eol_date"
                                               value="{{ old('asset_eol_date', $item->asset_eol_date ? $item->asset_eol_date->format('Y-m-d') : '') }}">
                                        <x-form.error name="asset_eol_date" />
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('next_audit_date') ? 'has-error' : '' }}">
                                    <label for="next_audit_date" class="col-md-3 control-label">下次盘点日期</label>
                                    <div class="col-md-4">
                                        <input type="date" class="form-control" name="next_audit_date" id="next_audit_date"
                                               value="{{ old('next_audit_date', $item->next_audit_date ? $item->next_audit_date->format('Y-m-d') : '') }}">
                                        <x-form.error name="next_audit_date" />
                                    </div>
                                </div>

                                <div class="form-group {{ $errors->has('expected_checkin') ? 'has-error' : '' }}">
                                    <label for="expected_checkin" class="col-md-3 control-label">预计归还日期</label>
                                    <div class="col-md-4">
                                        <input type="date" class="form-control" name="expected_checkin" id="expected_checkin"
                                               value="{{ old('expected_checkin', $item->expected_checkin ? $item->expected_checkin->format('Y-m-d') : '') }}">
                                        <x-form.error name="expected_checkin" />
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="box-footer">
                    <a href="{{ $isEdit ? route('assets.stockin.show', $stockInForm) : route('assets.stockin') }}"
                       class="btn btn-default">取消</a>
                    <button type="submit" class="btn btn-warning pull-right">
                        {{ $isEdit ? '保存并重新提交' : '提交入库申请' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
    // 型号随设备类型过滤：仅显示当前分类下的型号，分类切换时清空不匹配的选中项
    function filterModels() {
        var category = $('#category_id').val();
        var $model = $('#model_select_id');
        var visible = 0;

        $model.find('option').each(function () {
            var $option = $(this);

            if (! $option.val()) {
                return;
            }

            var match = category && String($option.attr('data-category')) === String(category);
            $option.toggle(match);

            if (match) {
                visible++;
            } else if ($option.is(':selected')) {
                $option.prop('selected', false);
            }
        });

        $model.find('option:first').text(category ? '请选择型号' : '请先选择设备类型');

        if (! category || visible === 0) {
            $model.val('');
        }
    }

    // 折叠区展开/收起（沿用原新增资产页的 caret 交互）
    function bindCollapse(linkId, iconId, detailId) {
        $(linkId).on('click', function () {
            $(detailId).fadeToggle(100);
            $(iconId).toggleClass('fa-caret-right fa-caret-down');
        });
    }

    // 型号字段集的自定义字段（与原新增资产页同一接口）
    var transformedOldValues = {};

    function fetchCustomFields() {
        var oldValues = $('#custom_fields_content').find('input,select,textarea').serializeArray();

        for (var i in oldValues) {
            transformedOldValues[oldValues[i].name] = oldValues[i].value;
        }

        var modelId = $('#model_select_id').val();

        if (! modelId) {
            $('#custom_fields_content').html('');
            return;
        }

        $.ajax({
            type: 'GET',
            url: "{{ config('app.url') }}/models/" + modelId + "/custom_fields",
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            },
            dataType: 'html',
            success: function (data) {
                $('#custom_fields_content').html(data);
                $('#custom_fields_content select').select2();

                $('#custom_fields_content').find('input,select,textarea').each(function (index, elem) {
                    if (transformedOldValues[elem.name]) {
                        $(elem).val(transformedOldValues[elem.name]).trigger('change');
                    }
                });
            }
        });
    }

    $(function () {
        filterModels();
        $('#category_id').on('change', filterModels);

        bindCollapse('#optional_info', '#optional_info_icon', '#optional_details');
        bindCollapse('#order_info', '#order_info_icon', '#order_details');

        $('#model_select_id').on('change', function () {
            // 通过「新建」弹窗创建的型号没有 data-category，补记当前分类以免被过滤隐藏
            var $selected = $(this).find('option:selected');

            if ($selected.val() && ! $selected.attr('data-category') && $('#category_id').val()) {
                $selected.attr('data-category', $('#category_id').val());
            }

            fetchCustomFields();
        });

        @if ($isEdit || old('model_id'))
            // 编辑或校验失败回显时展开可选区并加载自定义字段
            $('#optional_info').trigger('click');
            fetchCustomFields();
        @endif
    });
</script>
@stop
