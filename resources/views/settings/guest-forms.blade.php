@extends('layouts/default')

@section('title')
    访客申请权限管理
    @parent
@stop

@section('content')
    <style>
        /* 访客申请权限管理：仅作用于本页，避免单选按钮与文字、列内容重叠 */
        .guest-switch-table > thead > tr > th.guest-col-status { width: 230px; }
        .guest-switch-options {
            display: flex;
            align-items: center;
            gap: 18px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        .guest-switch-options label.radio-inline {
            display: inline-flex;
            align-items: center;
            margin: 0;
            padding-left: 22px;
            white-space: nowrap;
        }
        .guest-switch-options label.radio-inline input[type="radio"] {
            margin-left: -22px;
            margin-right: 6px;
            position: relative;
        }
    </style>
    <div class="row">
        <div class="col-md-12">

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">访客通道开关</h2>
            </div>
            <form method="POST" action="{{ route('settings.guest_forms.save') }}" id="guestSwitchesForm">
                @csrf
                <div class="box-body">
                    <p class="help-block">
                        关闭后仅拦截「扫码进入」与「新提交」，已提交的在途单据仍可刷新进度与签字；关闭状态下也无法再生成该类型的新二维码。
                    </p>
                    <table class="table table-striped guest-switch-table">
                        <thead>
                        <tr>
                            <th style="width: 180px;">通道</th>
                            <th class="guest-col-status">状态</th>
                            <th>说明</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ([
                            'guest_asset_form_enabled' => ['资产申请 / 退还', '扫码提交资产领用申请与资产退还申请'],
                            'guest_accessory_form_enabled' => ['配件申请', '表单尚未上线，仅保留开关'],
                            'guest_consumable_form_enabled' => ['耗材申请', '扫码提交耗材领用申请'],
                            'guest_component_form_enabled' => ['组件申请', '表单尚未上线，仅保留开关'],
                        ] as $field => [$label, $help])
                            <tr>
                                <td><strong>{{ $label }}</strong></td>
                                <td>
                                    <div class="guest-switch-options">
                                        <label class="radio-inline">
                                            <input type="radio" name="{{ $field }}" value="1" @checked($settings->{$field})> 启用
                                        </label>
                                        <label class="radio-inline">
                                            <input type="radio" name="{{ $field }}" value="0" @checked(! $settings->{$field})> 关闭
                                        </label>
                                    </div>
                                </td>
                                <td>{{ $help }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="box-footer">
                    <span class="help-block" style="margin:0;">
                        切换「启用 / 关闭」后即时保存，无需额外操作。
                    </span>
                </div>
            </form>
            <script>
                (function () {
                    var form = document.getElementById('guestSwitchesForm');
                    form.querySelectorAll('input[type="radio"]').forEach(function (input) {
                        input.addEventListener('change', function () { form.submit(); });
                    });
                })();
            </script>
        </div>

        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">生成二维码</h2>
            </div>
            <form method="POST" action="{{ route('settings.guest_forms.store') }}">
                @csrf
                <div class="box-body row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>类型</label>
                            <select name="form_type" class="form-control">
                                @foreach ($issuableTypes as $type)
                                    <option value="{{ $type }}">{{ $types[$type]['label'] ?? $type }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>批次名称</label>
                            <input type="text" name="batch_name" class="form-control" maxlength="100" placeholder="如：一楼前台">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>有效期</label>
                            <select name="ttl_days" class="form-control">
                                <option value="30" selected>30 天</option>
                                <option value="7">7 天</option>
                                <option value="1">1 天</option>
                                <option value="0">长期有效</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="box-footer">
                    <button type="submit" class="btn btn-primary">生成</button>
                    <span class="help-block" style="display:inline-block;margin-left:12px;">
                        配件 / 组件表单尚未上线，暂不提供二维码。
                    </span>
                </div>
            </form>
        </div>

        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">二维码批次</h2>
            </div>
            <div class="box-body table-responsive">
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th>批次</th>
                        <th>类型</th>
                        <th>状态</th>
                        <th>有效期至</th>
                        <th>创建时间</th>
                        <th style="width: 150px;">二维码</th>
                        <th style="width: 260px;">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($tokens as $token)
                        @php
                            $formPath = match ($token->form_type) {
                                \App\Models\GuestFormToken::TYPE_ASSET_RETURN => 'return-form',
                                \App\Models\GuestFormToken::TYPE_CONSUMABLE => 'consumable-request-form',
                                default => 'request-form',
                            };
                            $formUrl = url('/m/'.$formPath.'?k='.$token->token);
                        @endphp
                        <tr>
                            <td>{{ $token->batch_name ?: '未命名' }}<br><small class="text-muted">#{{ $token->id }}</small></td>
                            <td>{{ $token->typeLabel() }}</td>
                            <td>
                                @if ($token->isRevoked())
                                    <span class="label label-default">已作废</span>
                                @elseif ($token->isExpired())
                                    <span class="label label-warning">已过期</span>
                                @else
                                    <span class="label label-success">有效</span>
                                @endif
                            </td>
                            <td>{{ $token->expires_at ? $token->expires_at->format('Y-m-d H:i') : '长期有效' }}</td>
                            <td>{{ $token->created_at ? $token->created_at->format('Y-m-d H:i') : '-' }}</td>
                            <td>
                                @if ($token->isUsable())
                                    <img src="{{ route('settings.guest_forms.qr', $token) }}" alt="二维码" width="110" height="110">
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if ($token->isUsable())
                                    <a href="{{ route('settings.guest_forms.print', $token) }}" target="_blank" class="btn btn-sm btn-default">打印</a>
                                @endif
                                <button type="button" class="btn btn-sm btn-default" data-copy="{{ $formUrl }}">复制链接</button>
                                @if ($token->isUsable())
                                    <form method="POST" action="{{ route('settings.guest_forms.revoke', $token) }}" style="display:inline-block"
                                          onsubmit="return confirm('作废后该二维码立即失效，确定继续？');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger">作废</button>
                                    </form>
                                @elseif ($token->isRevoked())
                                    <form method="POST" action="{{ route('settings.guest_forms.destroy', $token) }}" style="display:inline-block"
                                          onsubmit="return confirm('作废记录删除后，已提交的表单数据不受影响，但无法再追溯该批次来源。确定删除？');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">删除</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted">还没有生成任何二维码。</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    <script>
        document.querySelectorAll('[data-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                const text = button.getAttribute('data-copy');
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(function () {
                        button.textContent = '已复制';
                        setTimeout(function () { button.textContent = '复制链接'; }, 1500);
                    });
                } else {
                    window.prompt('复制以下链接', text);
                }
            });
        });
    </script>
@stop
