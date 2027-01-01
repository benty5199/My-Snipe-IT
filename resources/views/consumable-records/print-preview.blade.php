{{-- 耗材记录 → 申请记录：打印预览（A4 横向）。
     签名取自已保存的 base64 图片，按行高等比缩放，保证与每行文字对齐且清晰。 --}}
@extends('layouts.default')

@section('title')
    打印预览 - 耗材申请记录
@stop

@section('content')
    <div class="row no-print">
        <div class="col-md-12" style="margin-bottom:10px;">
            <a href="{{ route('consumables.records.print', request()->query()) }}" class="btn btn-default btn-sm">
                <i class="fa fa-arrow-left"></i> 修改打印范围
            </a>
            <a href="{{ route('consumables.records') }}" class="btn btn-default btn-sm">返回记录列表</a>
            <button type="button" class="btn btn-primary btn-sm pull-right" onclick="window.print()">
                <i class="fa fa-print"></i> 打印
            </button>
        </div>
    </div>

    @if ($truncated)
        <div class="alert alert-warning no-print">
            匹配记录共 {{ $total }} 条，单次最多打印 {{ \App\Http\Controllers\Consumables\ConsumableRequestPrintController::MAX_ROWS }} 条，
            请缩小时间范围后分批打印。
        </div>
    @endif

    <div class="print-area">
        <h3 style="text-align:center; margin:6px 0 2px;">耗材领用申请记录</h3>
        <p style="text-align:center; color:#666; margin:0 0 4px; font-size:12px;">
            打印时间：{{ now()->format('Y-m-d H:i') }}　共 {{ $forms->count() }} 条
        </p>
        <p style="text-align:center; color:#888; margin:0 0 8px; font-size:11px;">
            {{ collect([
                    $filters['date_start'] ? '提交时间起 '.$filters['date_start'] : null,
                    $filters['date_end'] ? '提交时间止 '.$filters['date_end'] : null,
                    $filters['status'] ? '状态 '.collect($statuses)->firstWhere('value', $filters['status'])?->label() : null,
                    $filters['department'] ? '部门 '.$filters['department'] : null,
                    $filters['applicant_name'] ? '申请人 '.$filters['applicant_name'] : null,
                ])->filter()->implode('　') ?: '范围：全部记录' }}
        </p>

        <table class="table table-bordered print-table">
            <thead>
                <tr>
                    <th style="width:12%;">申请单编号</th>
                    <th style="width:8%;">申请人</th>
                    <th style="width:10%;">部门</th>
                    <th style="width:10%;">耗材类型</th>
                    <th style="width:6%;">申请数量</th>
                    <th style="width:16%;">分配耗材</th>
                    <th style="width:8%;">审批人</th>
                    <th style="width:7%;">状态</th>
                    <th style="width:10%;">提交时间</th>
                    <th style="width:7%;">申请人签名</th>
                    <th style="width:7%;">审批人签名</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($forms as $form)
                    <tr>
                        <td>{{ $form->form_no }}</td>
                        <td>{{ $form->applicant_name ?: optional($form->user)->name }}</td>
                        <td>{{ $form->department ?: '—' }}</td>
                        <td>{{ $form->requested_category_name ?: optional($form->requestedCategory)->name ?: '—' }}</td>
                        <td style="text-align:center;">{{ $form->requested_quantity }}</td>
                        <td>
                            {{ $form->assigned_consumable_name ?: '—' }}
                            @if ($form->assigned_quantity)
                                <span style="color:#888;">× {{ $form->assigned_quantity }}</span>
                            @endif
                        </td>
                        <td>{{ trim(optional($form->reviewerSigner)->first_name.' '.optional($form->reviewerSigner)->last_name) ?: (trim(optional($form->reviewer)->first_name.' '.optional($form->reviewer)->last_name) ?: '—') }}</td>
                        <td>{{ $form->status->label() }}</td>
                        <td>{{ optional($form->created_at)->format('Y-m-d H:i') }}</td>
                        <td class="sign-cell">
                            @if ($form->signature_data)
                                <img src="data:image/png;base64,{{ $form->signature_data }}" alt="申请人签名" class="sign-img">
                            @else
                                —
                            @endif
                        </td>
                        <td class="sign-cell">
                            @if ($form->reviewer_signature_data)
                                <img src="data:image/png;base64,{{ $form->reviewer_signature_data }}" alt="审批人签名" class="sign-img">
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" style="text-align:center; color:#999;">没有符合条件的记录</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="11">
                        <div class="sign-footer">
                            <span class="sign-footer-label">主管负责人签字：</span>
                            <span class="sign-footer-line"></span>
                        </div>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
@stop

@section('moar_scripts')
<style nonce="{{ csrf_token() }}">
.print-table { font-size: 11px; margin-bottom: 18px; }
.print-table > thead > tr > th,
.print-table > tbody > tr > td { padding: 3px 4px; vertical-align: middle; }
.sign-cell { text-align: center; padding: 1px 2px !important; }
.sign-img { max-height: 22px; max-width: 100%; display: block; margin: 0 auto; }
.sign-footer { margin-top: 0; font-size: 13px; }

/* 签字位独立于表格框外：去掉表格底框与表尾单元格边框，行高约为普通行的 2 倍 */
.print-table { border-bottom: 0 !important; }
.print-table tfoot td { border: none !important; padding: 14px 4px 6px !important; }
.sign-footer-label { display: inline-block; }
.sign-footer-line { display: inline-block; width: 220px; border-bottom: 1px solid #333; height: 22px; vertical-align: bottom; }

@media print {
    @page { size: A4 landscape; margin: 8mm; }

    /* 签字位放在表格 tfoot 中：打印分页时浏览器会在每页底部重复表尾 */
    .print-table tfoot { display: table-footer-group; }
    .sign-footer { margin-top: 0; }
    .main-header, .main-sidebar, .main-footer, .content-header, .no-print, .navbar, .left-side { display: none !important; }
    .content-wrapper, .right-side, .wrapper { min-height: 0 !important; margin: 0 !important; padding: 0 !important; }
    .print-area { padding: 0; }
    body { background: #fff; }
    a[href]:after { content: none; }
    .print-table { font-size: 10px; }
    .sign-img { max-height: 20px; }
    .print-table tr { page-break-inside: avoid; }
}
</style>
@stop
