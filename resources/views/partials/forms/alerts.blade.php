{{-- 通用会话提示：成功 / 错误 / 表单校验错误 --}}
@if (session('success'))
    <div class="row">
        <div class="col-md-12">
            <div class="alert alert-success">{{ session('success') }}</div>
        </div>
    </div>
@endif

@if (session('error'))
    <div class="row">
        <div class="col-md-12">
            <div class="alert alert-danger">{{ session('error') }}</div>
        </div>
    </div>
@endif

@if ($errors->any())
    <div class="row">
        <div class="col-md-12">
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        </div>
    </div>
@endif
