@extends('guest.layout')

@section('title', '资产退还申请')

@section('content')
    <div class="card" id="resultCard" style="display:none">
        <h2>提交结果</h2>
        <div class="field">
            <label>单号</label>
            <input type="text" id="resultFormNo" readonly>
        </div>
        <div class="kv"><span>当前状态</span><span id="resultStatus">-</span></div>
        <div class="kv"><span>提交时间</span><span id="resultCreated">-</span></div>
        <div class="kv"><span>申请人</span><span id="resultName">-</span></div>
        <div class="kv"><span>工号</span><span id="resultEmp">-</span></div>
        <div class="kv"><span>部门</span><span id="resultDept">-</span></div>
        <div class="kv"><span>手机</span><span id="resultPhone">-</span></div>
        <div class="kv"><span>办公地点</span><span id="resultOffice">-</span></div>
        <div class="kv"><span>退还设备</span><span id="resultDevice">-</span></div>
        <div class="kv hidden" id="reviewNoteRow"><span>管理员意见</span><span id="reviewNote">-</span></div>
        <div class="field" id="signedBlock" style="margin-top:12px">
            <label>申请人签名</label>
            <img class="sign-img" id="signedImage" alt="电子签名">
            <div class="hint" id="signedAt"></div>
        </div>
        <div class="row" style="margin-top:14px">
            <button type="button" class="btn btn-ghost btn-sm" id="btnRefresh">刷新状态</button>
            <button type="button" class="btn btn-ghost btn-sm" id="btnAgain">再填一张</button>
        </div>
    </div>

    <div class="card" id="myFormsCard">
        <h2>我的退还单</h2>
        <div id="myFormsList"></div>
        <div class="field" style="margin-top:14px">
            <label>用「工号」找回（单号可留空，填工号即可列出全部单据）</label>
            <div class="row">
                <input type="text" id="findEmpNo" placeholder="工号，如 90003">
                <input type="text" id="findFormNo" placeholder="单号（可选）">
            </div>
            <button type="button" class="btn btn-ghost btn-sm" id="btnFindRecord" style="margin-top:8px">查询并打开</button>
            <div id="findResults" style="margin-top:8px"></div>
        </div>
    </div>

    <form id="returnForm">
        <div class="card">
            <h2>申请人信息</h2>
            <div class="field">
                <label>员工号</label>
                <div class="with-icon">
                    <input type="text" id="employeeNumber" maxlength="191" placeholder="请输入员工号">
                    <button type="button" class="icon-btn" data-lookup="employeeNumber" aria-label="查询员工">&#128269;</button>
                </div>
                <div class="hint">先输入工号并点放大镜，带出员工信息后可选择其名下设备。</div>
            </div>
            <div class="field">
                <label>姓名</label>
                <div class="with-icon">
                    <input type="text" id="applicantName" maxlength="191" placeholder="请输入姓名">
                    <button type="button" class="icon-btn" data-lookup="applicantName" aria-label="查询员工">&#128269;</button>
                </div>
            </div>
            <div class="field">
                <label>部门名称</label>
                <input type="text" id="department" maxlength="191" placeholder="请输入部门名称">
            </div>
            <div class="field">
                <label>手机号码</label>
                <input type="tel" id="phone" maxlength="11" inputmode="numeric" placeholder="11 位手机号">
            </div>
            <div class="field">
                <label>办公地点</label>
                <input type="text" id="officeLocation" maxlength="191" placeholder="请输入办公地点">
            </div>
        </div>

        <div class="card">
            <h2>退还设备</h2>
            <div class="field">
                <label>设备型号（点击选择退还资产）</label>
                <select id="assetSelect">
                    <option value="">请先查询员工</option>
                </select>
            </div>
            <div class="row">
                <div class="field">
                    <label>资产号</label>
                    <input type="text" id="assetTag" readonly placeholder="自动带出">
                </div>
                <div class="field">
                    <label>序列号</label>
                    <input type="text" id="serial" readonly placeholder="自动带出">
                </div>
            </div>
            <div class="field">
                <label>补充说明（可选）</label>
                <textarea id="extraNote" maxlength="2000" placeholder="如设备状况、退还原因等"></textarea>
            </div>
        </div>

        <div class="card">
            <h2>电子签名</h2>
            <div class="field">
                <div class="sign-trigger" id="signArea">
                    <span id="signPlaceholder">点击此处手写签名</span>
                    <span class="sign-trigger-sub">将打开全屏签名板</span>
                </div>
                <img class="sign-img hidden" id="signPreview" alt="签名预览" style="margin-top:10px;max-height:140px">
            </div>
            <button type="button" class="btn btn-ghost btn-sm" id="btnClearSign">清除重写</button>
        </div>

        <button type="submit" class="btn" id="btnSubmit">提交退还申请</button>
        <div class="hint" style="text-align:center;margin-top:10px">提交即完成签字，管理员回收设备后流程结束。</div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const TOKEN_KEY = @json($tokenKey);
    const STORE_KIND = 'return';
    const STATUS_URL = '/m/return-form/';
    const form = document.getElementById('returnForm');
    const resultCard = document.getElementById('resultCard');
    let selectedUserId = null;
    let current = null;

    function esc(text) {
        return String(text == null ? '' : text).replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    /** 全屏签名结果：退还单的签字随表单一起提交，无需单独的保存接口。 */
    let signData = '';

    const signModal = GF.SignatureModal({
        hint: '请将手机横过来，横向书写签名',
        onSave: async function (dataUrl) {
            signData = dataUrl;
            document.getElementById('signPlaceholder').textContent = '已签名，点击可重新签名';
            document.getElementById('signedImage').src = dataUrl;
            const preview = document.getElementById('signPreview');
            preview.src = dataUrl;
            preview.classList.remove('hidden');
            return true;
        }
    });

    document.getElementById('signArea').addEventListener('click', function () {
        signModal.open();
    });

    async function loadAssets(userId) {
        const select = document.getElementById('assetSelect');
        select.innerHTML = '<option value="">加载中…</option>';
        const res = await GF.get('/m/user-assets?k=' + encodeURIComponent(TOKEN_KEY) + '&user_id=' + encodeURIComponent(userId));
        if (!res.ok) {
            select.innerHTML = '<option value="">加载失败</option>';
            GF.toast(GF.errorMessage(res));
            return;
        }
        const rows = res.data.rows || [];
        if (!rows.length) {
            select.innerHTML = '<option value="">该员工名下没有在用的资产</option>';
            return;
        }
        select.innerHTML = '<option value="">请选择要退还的设备</option>' + rows.map(function (row) {
            return '<option value="' + row.id + '" data-tag="' + esc(row.asset_tag) + '" data-serial="' + esc(row.serial || '') +
                '" data-model="' + esc(row.model || '') + '">' + esc(row.model || '未知型号') + ' · ' + esc(row.asset_tag) + '</option>';
        }).join('');
    }

    function applyUser(row) {
        selectedUserId = row.id;
        document.getElementById('department').value = row.department || '';
        document.getElementById('applicantName').value = row.name || '';
        document.getElementById('employeeNumber').value = row.employee_number || '';
        document.getElementById('phone').value = row.phone || '';
        document.getElementById('officeLocation').value = row.office_location || '';
        loadAssets(row.id);
        GF.toast('已带入员工信息');
    }

    function pickUser(rows) {
        const mask = document.createElement('div');
        mask.className = 'picker';
        mask.innerHTML = '<div class="picker-box"><h3>选择员工</h3>' + rows.map(function (row, index) {
            return '<div class="picker-item" data-index="' + index + '">' + esc(row.name) +
                '<small>' + esc(row.employee_number || '无工号') + ' · ' + esc(row.department || '无部门') + '</small></div>';
        }).join('') + '</div>';
        mask.addEventListener('click', function (event) {
            const target = event.target.closest('.picker-item');
            if (target) {
                applyUser(rows[Number(target.dataset.index)]);
                document.body.removeChild(mask);
            } else if (event.target === mask) {
                document.body.removeChild(mask);
            }
        });
        document.body.appendChild(mask);
    }

    document.querySelectorAll('[data-lookup]').forEach(function (button) {
        button.addEventListener('click', async function () {
            const input = document.getElementById(button.dataset.lookup);
            const keyword = (input.value || '').trim();
            if (!keyword) { GF.toast('请先输入姓名或工号'); return; }
            const res = await GF.get('/m/lookup-user?k=' + encodeURIComponent(TOKEN_KEY) + '&keyword=' + encodeURIComponent(keyword));
            if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }
            const rows = (res.data.rows || []);
            if (!rows.length) { GF.toast('未找到匹配的员工，请确认工号或姓名'); return; }
            if (rows.length === 1) { applyUser(rows[0]); return; }
            pickUser(rows);
        });
    });

    document.getElementById('assetSelect').addEventListener('change', function () {
        const option = this.options[this.selectedIndex];
        document.getElementById('assetTag').value = option.dataset.tag || '';
        document.getElementById('serial').value = option.dataset.serial || '';
    });

    document.getElementById('btnClearSign').addEventListener('click', function () {
        signData = '';
        document.getElementById('signPlaceholder').textContent = '点击此处手写签名';
        document.getElementById('signedImage').src = '';
        const preview = document.getElementById('signPreview');
        preview.classList.add('hidden');
        preview.src = '';
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        if (!selectedUserId) { GF.toast('请先用放大镜查询并选择员工'); return; }

        const assetSelect = document.getElementById('assetSelect');
        if (!assetSelect.value) { GF.toast('请选择要退还的设备'); return; }

        const signature = signData;
        if (!signature) { GF.toast('请先手写签名'); return; }
        // 兜底：压缩未生效（如微信缓存旧版）时签名会超大，提前拦截避免提交 500
        const commaIdx = signature.indexOf(',');
        const b64Len = commaIdx > -1 ? signature.length - commaIdx - 1 : signature.length;
        if (b64Len > 300000) {
            GF.toast('签名图片过大，请下拉刷新页面后重新签名');
            return;
        }

        const option = assetSelect.options[assetSelect.selectedIndex];
        const payload = {
            department: document.getElementById('department').value.trim(),
            applicant_name: document.getElementById('applicantName').value.trim(),
            employee_number: document.getElementById('employeeNumber').value.trim(),
            phone: document.getElementById('phone').value.trim(),
            office_location: document.getElementById('officeLocation').value.trim(),
            user_id: selectedUserId,
            asset_id: Number(assetSelect.value),
            signature_data: signature,
            extra_note: document.getElementById('extraNote').value.trim() || null
        };

        const btn = document.getElementById('btnSubmit');
        btn.disabled = true;
        btn.textContent = '提交中…';

        const res = await GF.post('/m/return-form?k=' + encodeURIComponent(TOKEN_KEY), payload);

        btn.disabled = false;
        btn.textContent = '提交退还申请';

        if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }

        const entry = {
            kind: STORE_KIND,
            form_id: res.data.form_id,
            form_no: res.data.form_no,
            token: res.data.form_token,
            status_label: res.data.status_label,
            payload: payload
        };
        GF.saveForm(entry);
        current = entry;
        renderList();
        form.style.display = 'none';
        resultCard.style.display = '';
        document.getElementById('resultFormNo').value = res.data.form_no;
        document.getElementById('resultStatus').textContent = res.data.status_label || '已提交';
        document.getElementById('resultDevice').textContent = (option.dataset.model || '') + ' · ' + (option.dataset.tag || '');
        document.getElementById('signedImage').src = signature;
        GF.toast('提交成功，请记录单号');
        refresh();
    });

    async function refresh() {
        const saved = current;
        if (!saved || saved.kind !== STORE_KIND) { return; }
        if (!saved.form_id || !/^\d+$/.test(String(saved.form_id))) { return; }

        const res = await GF.get(STATUS_URL + saved.form_id + '/status?t=' + encodeURIComponent(saved.token));
        if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }

        const data = res.data;
        document.getElementById('resultFormNo').value = data.form_no;
        document.getElementById('resultStatus').textContent = data.status_label;
        document.getElementById('resultCreated').textContent = data.created_at || '-';
        document.getElementById('resultDevice').textContent = (data.assigned && data.assigned.model ? data.assigned.model : '') +
            ' · ' + (data.assigned && data.assigned.asset_tag ? data.assigned.asset_tag : '');

        if (data.applicant) {
            document.getElementById('resultName').textContent = data.applicant.applicant_name || '-';
            document.getElementById('resultEmp').textContent = data.applicant.employee_number || '-';
            document.getElementById('resultDept').textContent = data.applicant.department || '-';
            document.getElementById('resultPhone').textContent = data.applicant.phone || '-';
            document.getElementById('resultOffice').textContent = data.applicant.office_location || '-';
        }

        const noteRow = document.getElementById('reviewNoteRow');
        if (data.review_note) {
            noteRow.classList.remove('hidden');
            document.getElementById('reviewNote').textContent = data.review_note;
        } else {
            noteRow.classList.add('hidden');
        }

        if (data.signature_data) {
            document.getElementById('signedImage').src = 'data:image/png;base64,' + data.signature_data;
            document.getElementById('signedAt').textContent = data.signed_at ? ('签字时间：' + data.signed_at) : '';
        }
    }

    document.getElementById('btnRefresh').addEventListener('click', async function () {
        await refresh();
        GF.toast('已刷新');
    });

    document.getElementById('btnAgain').addEventListener('click', function () {
        current = null;
        selectedUserId = null;
        resultCard.style.display = 'none';
        form.style.display = '';
        form.reset();
        renderList();
        document.getElementById('assetSelect').innerHTML = '<option value="">请先查询员工</option>';
        signData = '';
        document.getElementById('signPlaceholder').textContent = '点击此处手写签名';
        document.getElementById('signedImage').src = '';
        const preview = document.getElementById('signPreview');
        preview.classList.add('hidden');
        preview.src = '';
    });

    function renderList() {
        const items = GF.formsOfKind(STORE_KIND);
        const box = document.getElementById('myFormsList');

        if (!items.length) {
            box.innerHTML = '<div class="hint">本机暂无记录，可用下方「工号」找回。</div>';
            return;
        }

        box.innerHTML = items.map(function (item, index) {
            const isActive = current && String(current.form_id) === String(item.form_id);
            return '<div class="kv" style="cursor:pointer" data-open="' + index + '"><span>' + esc(item.form_no || '-') +
                '</span><span>' + (isActive ? '当前查看 · ' : '') + esc(item.status_label || '已提交') + '</span></div>';
        }).join('');

        box.querySelectorAll('[data-open]').forEach(function (row) {
            row.addEventListener('click', function () {
                openForm(items[Number(row.dataset.open)]);
            });
        });
    }

    function openForm(entry) {
        if (!entry) { return; }

        current = entry;
        form.style.display = 'none';
        resultCard.style.display = '';
        document.getElementById('resultFormNo').value = entry.form_no || '';
        document.getElementById('resultStatus').textContent = entry.status_label || '已提交';
        renderList();
        refresh();
    }

    document.getElementById('btnFindRecord').addEventListener('click', async function () {
        const formNo = document.getElementById('findFormNo').value.trim();
        const empNo = document.getElementById('findEmpNo').value.trim();
        const box = document.getElementById('findResults');

        if (!formNo && !empNo) { GF.toast('请填写工号（单号可选）'); return; }

        const res = await GF.get('/m/find-record?k=' + encodeURIComponent(TOKEN_KEY) + '&form_no=' + encodeURIComponent(formNo) + '&employee_number=' + encodeURIComponent(empNo));

        if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }

        if (res.data.rows) {
            const rows = res.data.rows.filter(function (row) { return row.kind === STORE_KIND; });

            if (!rows.length) {
                box.innerHTML = '';
                GF.toast('该工号暂无退还单据');
                return;
            }

            box.innerHTML = rows.map(function (row, index) {
                return '<div class="kv" style="cursor:pointer" data-pick="' + index + '"><span>' + esc(row.form_no) +
                    '</span><span>' + esc(row.status_label || '') + ' · ' + esc(row.created_at || '') + '</span></div>';
            }).join('');

            box.querySelectorAll('[data-pick]').forEach(function (item) {
                item.addEventListener('click', function () {
                    const row = rows[Number(item.dataset.pick)];
                    const entry = {
                        kind: STORE_KIND,
                        form_id: row.form_id,
                        form_no: row.form_no,
                        token: row.form_token,
                        status_label: row.status_label
                    };

                    GF.saveForm(entry);
                    openForm(entry);
                    box.innerHTML = '';
                    GF.toast('已打开该单据');
                });
            });

            return;
        }

        if (res.data.kind !== STORE_KIND) { GF.toast('该单是资产申请单，请到申请表单页查询'); return; }

        const entry = {
            kind: STORE_KIND,
            form_id: res.data.form_id,
            form_no: res.data.form_no,
            token: res.data.form_token,
            status_label: res.data.status_label
        };

        GF.saveForm(entry);
        openForm(entry);
        GF.toast('已打开该单据');
    });

    const items = GF.formsOfKind(STORE_KIND);
    renderList();

    if (items.length) {
        openForm(items[0]);
    }
})();
</script>
@endpush
