{{--
    耗材采购申请明细表单（创建 / 退回后编辑共用）。

    传入变量：
      $action       表单提交地址
      $order        null=新建；模型实例=编辑（预填明细）
      $submitLabel  提交按钮文案
--}}
@php
    $isEdit = isset($order) && $order;
    // 透传入口列表 return_to：编辑提交 / 取消后仍回到原入口列表。
    // 仅透传合法值（命名路由或同源 URL），外站/无效值丢弃，避免出现在页面 HTML。
    $returnTo = request('return_to');
    $returnToQuery = \App\Helpers\Helper::returnToQuery(is_string($returnTo) ? $returnTo : null);
@endphp
<form method="POST" action="{{ $action }}{{ $returnToQuery }}" id="purchase-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    <div class="box-body table-responsive">
        <table class="table table-bordered" id="items-table">
            <thead>
                <tr>
                    <th style="width:60px;">序号</th>
                    <th>耗材</th>
                    <th style="width:160px;">分类</th>
                    <th style="width:140px;">要货量</th>
                    <th style="width:70px;">操作</th>
                </tr>
            </thead>
            <tbody id="items-tbody">
                {{-- 由 JS 动态插入（编辑时由 #existing-items 预填） --}}
            </tbody>
        </table>
        <button type="button" class="btn btn-default btn-sm" id="add-row">
            <i class="fa fa-plus"></i> 添加一行
        </button>
    </div>
    <div class="box-body">
        <div class="form-group">
            <label class="col-md-2 control-label">补充说明</label>
            <div class="col-md-10">
                <textarea class="form-control" name="applicant_note" rows="2" maxlength="1000"
                          placeholder="可选：交期要求、用途说明等">{{ old('applicant_note', $isEdit ? $order->applicant_note : '') }}</textarea>
            </div>
        </div>
    </div>
    <div class="box-footer">
        <button type="submit" class="btn btn-warning">
            <i class="fa fa-paper-plane"></i> {{ $submitLabel ?? '提交采购申请' }}
        </button>
        @if ($isEdit)
            <a href="{{ route('consumables.purchase.show', $order) }}{{ $returnToQuery }}" class="btn btn-default">取消</a>
        @endif
    </div>
</form>

@if ($isEdit)
    @php
        $existingItems = $order->items->map(fn ($i) => [
            'id' => $i->consumable_id,
            'name' => $i->consumable_name,
            'category' => $i->category_name,
            'qty' => $i->requested_qty,
        ])->values();
    @endphp
    <script type="application/json" id="existing-items">@json($existingItems)</script>
@endif
