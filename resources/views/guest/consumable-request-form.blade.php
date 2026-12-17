@extends('guest.layout')

@section('title', '耗材申请')

@section('content')
    <div class="card" id="statusCard" style="display:none">
        <h2>申请进度</h2>
        <div class="kv"><span>单号</span><span id="statusFormNo">-</span></div>
        <div class="kv"><span>当前状态</span><span id="statusLabel">-</span></div>
        <div class="kv"><span>提交时间</span><span id="statusCreated">-</span></div>
        <div class="kv hidden" id="reviewNoteRow"><span>管理员意见</span><span id="reviewNote">-</span></div>
        <div class="row" style="margin-top:12px">
            <button type="button" class="btn btn-ghost btn-sm" id="btnRefresh">刷新状态</button>
            <button type="button" class="btn btn-ghost btn-sm" id="btnAgain">再填一张</button>
        </div>
    </div>

    <div class="card" id="myFormsCard">
        <h2>我的耗材申请单</h2>
        <div id="myFormsList"></div>
        <div class="field" style="margin-top:14px">
            <label>用「工号」找回（单号可留空，填工号即可列出全部耗材申请单）</label>
            <div class="row">
                <input type="text" id="findEmpNo" placeholder="工号，如 90003">
                <input type="text" id="findFormNo" placeholder="单号（可选）">
            </div>
            <button type="button" class="btn btn-ghost btn-sm" id="btnFindRecord" style="margin-top:8px">查询并打开</button>
            <div id="findResults" style="margin-top:8px"></div>
        </div>
    </div>

    <form id="applyForm">
        <div class="card">
            <h2>申请人信息</h2>
            <div class="field">
                <label>部门名称</label>
                <input type="text" id="department" maxlength="191" placeholder="请输入部门名称">
            </div>
            <div class="field">
                <label>姓名</label>
                <div class="with-icon">
                    <input type="text" id="applicantName" maxlength="191" placeholder="请输入姓名">
                    <button type="button" class="icon-btn" data-lookup="applicantName" aria-label="查询员工">&#128269;</button>
                </div>
            </div>
            <div class="field">
                <label>员工号</label>
                <div class="with-icon">
                    <input type="text" id="employeeNumber" maxlength="191" placeholder="请输入员工号">
                    <button type="button" class="icon-btn" data-lookup="employeeNumber" aria-label="查询员工">&#128269;</button>
                </div>
                <div class="hint">输入姓名或工号后点右侧放大镜，可自动带入已登记信息。</div>
            </div>
            <div class="field">
                <label>手机号码</label>
                <input type="tel" id="phone" maxlength="11" inputmode="numeric" placeholder="11 位手机号">
            </div>
            <div class="field">
                <label>耗材使用地点</label>
                <input type="text" id="officeLocation" maxlength="191" placeholder="请输入耗材使用地点">
            </div>
        </div>

        <div class="card">
            <h2>申请耗材</h2>
            <div class="field">
                <label>申请耗材类型</label>
                <select id="categorySelect">
                    <option value="">请选择耗材类型</option>
                </select>
            </div>
            <div class="row">
                <div class="field">
                    <label>申请数量</label>
                    <input type="number" id="requestedQuantity" min="1" max="9999" inputmode="numeric" placeholder="请输入数量">
                </div>
                <div class="field">
                    <label>回收的旧耗材数量</label>
                    <input type="number" id="recycleQuantity" min="0" max="9999" inputmode="numeric" placeholder="无则填 0">
                </div>
            </div>
        </div>

        <div class="card">
            <h2>分配信息（由耗材管理员填写）</h2>
            <div class="row">
                <div class="field">
                    <label>耗材型号</label>
                    <input type="text" id="assignedConsumable" readonly placeholder="待分配">
                </div>
                <div class="field">
                    <label>分配数量</label>
                    <input type="text" id="assignedQuantity" readonly placeholder="待分配">
                </div>
            </div>
            <div class="field">
                <label>补充说明</label>
                <textarea id="assignedNote" readonly placeholder="由耗材管理员填写"></textarea>
            </div>
        </div>

        <div class="card">
            <h2>电子签名（申请人签字）</h2>
            <div class="kv"><span>签名状态</span><span id="signState">等待管理员分配耗材</span></div>
            <div class="sign-trigger" id="signArea" style="margin-top:10px">
                <span id="signPlaceholder">管理员分配耗材后可在此签字</span>
                <span class="sign-trigger-sub" id="signTriggerSub" style="display:none">点击此处全屏手写签名</span>
            </div>
            <div class="row" id="signActions" style="margin-top:10px;display:none"></div>
            <img class="sign-img hidden" id="signedImage" alt="电子签名" style="margin-top:10px">
            <div class="hint" id="signedAt"></div>
            <div class="hidden" id="clearSavedWrap" style="margin-top:10px">
                <button type="button" class="btn btn-ghost btn-sm" id="btnClearSaved">清除签名</button>
                <span class="hint" style="display:inline-block;margin-left:10px;">清除已保存的签名后，可重新手写签字。</span>
            </div>
        </div>

        <div class="hint hint-error hidden" id="returnHint"></div>
        <button type="submit" class="btn" id="btnSubmit">提交申请</button>
        <div class="hint" style="text-align:center;margin-top:10px">提交后请保留单号，管理员分配耗材后回到本页签字。</div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const CATEGORIES = @json($categories);
    const TOKEN_KEY = @json($tokenKey);
    const STORE_KIND = 'consumable_request';

    const form = document.getElementById('applyForm');
    const statusCard = document.getElementById('statusCard');
    const categorySelect = document.getElementById('categorySelect');
    const signActions = document.getElementById('signActions');
    let current = null;
    let submitted = false;
    /** 是否处于「保存已提交修改或退回后重新提交」模式。 */
    let resubmitMode = false;
    /** 上一次刷新时是否可以签字（用于进入待签字时重置签名板）。 */
    let lastCanSign = false;

    categorySelect.innerHTML = '<option value="">请选择耗材类型</option>' +
        CATEGORIES.map(function (c) { return '<option value="' + c.id + '">' + esc(c.name) + '</option>'; }).join('');

    function esc(text) {
        return String(text == null ? '' : text).replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function withKey(url) {
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'k=' + encodeURIComponent(TOKEN_KEY);
    }

    /** 申请人可编辑的字段（分配信息始终只读）。 */
    const EDITABLE_IDS = [
        'department', 'applicantName', 'employeeNumber', 'phone', 'officeLocation',
        'categorySelect', 'requestedQuantity', 'recycleQuantity'
    ];

    function setEditable(editable) {
        EDITABLE_IDS.forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) { return; }
            if (el.tagName === 'SELECT') { el.disabled = !editable; } else { el.readOnly = !editable; }
        });

        ['assignedConsumable', 'assignedQuantity', 'assignedNote'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) { el.readOnly = true; }
        });
    }

    function lockForm() {
        submitted = true;
        resubmitMode = false;
        setEditable(false);
        document.getElementById('btnSubmit').style.display = 'none';
        statusCard.style.display = '';
    }

    function unlockForm() {
        submitted = false;
        resubmitMode = false;
        setEditable(true);
        document.getElementById('btnSubmit').textContent = '提交申请';
        document.getElementById('btnSubmit').style.display = '';
        document.getElementById('returnHint').classList.add('hidden');
        statusCard.style.display = 'none';
    }

    function applyUser(row) {
        document.getElementById('department').value = row.department || '';
        document.getElementById('applicantName').value = row.name || '';
        document.getElementById('employeeNumber').value = row.employee_number || '';
        document.getElementById('phone').value = row.phone || '';
        document.getElementById('officeLocation').value = row.office_location || '';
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
            if (submitted) { GF.toast('已提交，无法修改'); return; }
            const input = document.getElementById(button.dataset.lookup);
            const keyword = (input.value || '').trim();
            if (!keyword) { GF.toast('请先输入姓名或工号'); return; }
            const res = await GF.get(withKey('/m/lookup-user?keyword=' + encodeURIComponent(keyword)));
            if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }
            const rows = (res.data.rows || []);
            if (!rows.length) { GF.toast('未找到匹配的员工，可继续手动填写'); return; }
            if (rows.length === 1) { applyUser(rows[0]); return; }
            pickUser(rows);
        });
    });

    /** 全屏签名板：点击签名区后打开，横屏书写，保存后自动关闭。 */
    const signModal = GF.SignatureModal({
        hint: '请将手机横过来，横向书写签名',
        onSave: async function (dataUrl) {
            if (!current) { return false; }

            const res = await GF.post('/m/consumable-request-form/' + current.form_id + '/sign?t=' + encodeURIComponent(current.token), {
                signature_data: dataUrl
            });

            if (!res.ok) { GF.toast(GF.errorMessage(res)); return false; }

            GF.toast(res.data.message || '签字成功');
            await refresh();
            return true;
        }
    });

    document.getElementById('signArea').addEventListener('click', function () {
        if (!current) { return; }
        signModal.open();
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (submitted) { return; }

        const categoryId = categorySelect.value;
        if (!categoryId) { GF.toast('请选择耗材类型'); return; }

        const quantity = Number(document.getElementById('requestedQuantity').value || 0);
        if (!(quantity >= 1)) { GF.toast('请输入正确的申请数量'); return; }

        const recycleRaw = document.getElementById('recycleQuantity').value;
        const recycle = recycleRaw === '' ? 0 : Number(recycleRaw);
        if (!(recycle >= 0)) { GF.toast('回收数量不能为负数'); return; }

        const payload = {
            department: document.getElementById('department').value.trim(),
            applicant_name: document.getElementById('applicantName').value.trim(),
            employee_number: document.getElementById('employeeNumber').value.trim(),
            phone: document.getElementById('phone').value.trim(),
            office_location: document.getElementById('officeLocation').value.trim(),
            requested_category_id: Number(categoryId),
            requested_category_name: categorySelect.options[categorySelect.selectedIndex].text,
            requested_quantity: quantity,
            recycle_quantity: recycle
        };

        const btn = document.getElementById('btnSubmit');
        const submitText = btn.textContent;
        btn.disabled = true;
        btn.textContent = '提交中…';

        const submitUrl = (resubmitMode && current)
            ? '/m/consumable-request-form/' + current.form_id + '/resubmit?t=' + encodeURIComponent(current.token)
            : withKey('/m/consumable-request-form');

        const res = await GF.post(submitUrl, payload);

        btn.disabled = false;
        btn.textContent = submitText;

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
        lockForm();
        renderList();
        document.getElementById('statusFormNo').textContent = res.data.form_no;
        document.getElementById('statusLabel').textContent = res.data.status_label || '已提交';
        GF.toast('提交成功，可在「我的耗材申请单」中再次进入');
        refresh();
    });

    async function refresh() {
        const saved = current;
        if (!saved || saved.kind !== STORE_KIND) { return; }
        if (!saved.form_id || !/^\d+$/.test(String(saved.form_id))) { return; }

        current = saved;
        const res = await GF.get('/m/consumable-request-form/' + saved.form_id + '/status?t=' + encodeURIComponent(saved.token));
        if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }

        const data = res.data;
        document.getElementById('statusFormNo').textContent = data.form_no;
        document.getElementById('statusLabel').textContent = data.status_label;

        if (data.applicant) {
            const applicant = data.applicant;

            document.getElementById('department').value = applicant.department || '';
            document.getElementById('applicantName').value = applicant.applicant_name || '';
            document.getElementById('employeeNumber').value = applicant.employee_number || '';
            document.getElementById('phone').value = applicant.phone || '';
            document.getElementById('officeLocation').value = applicant.office_location || '';
            document.getElementById('requestedQuantity').value = applicant.requested_quantity || 1;
            document.getElementById('recycleQuantity').value = applicant.recycle_quantity || 0;
            document.getElementById('assignedNote').value = data.extra_note || '';

            if (applicant.requested_category_id) {
                categorySelect.value = String(applicant.requested_category_id);
            }

            saved.payload = {
                department: applicant.department,
                applicant_name: applicant.applicant_name,
                employee_number: applicant.employee_number,
                phone: applicant.phone,
                office_location: applicant.office_location,
                requested_category_id: applicant.requested_category_id,
                requested_category_name: applicant.requested_category_name,
                requested_quantity: applicant.requested_quantity,
                recycle_quantity: applicant.recycle_quantity
            };
        }

        saved.status_label = data.status_label;
        GF.saveForm(saved);
        renderList();
        document.getElementById('statusCreated').textContent = data.created_at || '-';

        const noteRow = document.getElementById('reviewNoteRow');
        if (data.review_note) {
            noteRow.classList.remove('hidden');
            document.getElementById('reviewNote').textContent = data.review_note;
        } else {
            noteRow.classList.add('hidden');
        }

        if (data.assigned) {
            document.getElementById('assignedConsumable').value = data.assigned.consumable_name || '';
            document.getElementById('assignedQuantity').value = data.assigned.quantity != null ? data.assigned.quantity : '';
        }

        const signState = document.getElementById('signState');
        const signArea = document.getElementById('signArea');
        const placeholder = document.getElementById('signPlaceholder');
        const signedImage = document.getElementById('signedImage');

        const hasSignature = !!data.signature_data;
        const clearSavedWrap = document.getElementById('clearSavedWrap');

        if (data.can_sign) {
            signState.textContent = hasSignature ? '待签字（已有旧签名，可清除后重写）' : '请签字确认';
            signArea.style.display = '';
            signActions.style.display = 'none';
            placeholder.textContent = hasSignature ? '点击此处重新签名' : '点击此处签名';
            placeholder.style.display = '';
            document.getElementById('signTriggerSub').style.display = '';

            if (hasSignature) {
                signedImage.classList.remove('hidden');
                signedImage.src = 'data:image/png;base64,' + data.signature_data;
                document.getElementById('signedAt').textContent = data.signed_at ? ('上次签字时间：' + data.signed_at) : '';
            } else {
                signedImage.classList.add('hidden');
                document.getElementById('signedAt').textContent = '';
            }

            clearSavedWrap.classList.toggle('hidden', !hasSignature);
        } else if (hasSignature) {
            signState.textContent = '已签字';
            signArea.style.display = 'none';
            signActions.style.display = 'none';
            signedImage.classList.remove('hidden');
            signedImage.src = 'data:image/png;base64,' + data.signature_data;
            document.getElementById('signedAt').textContent = data.signed_at ? ('签字时间：' + data.signed_at) : '';
            clearSavedWrap.classList.add('hidden');
        } else {
            signState.textContent = '等待管理员分配耗材';
            signArea.style.display = '';
            signActions.style.display = 'none';
            signedImage.classList.add('hidden');
            document.getElementById('signedAt').textContent = '';
            placeholder.textContent = '管理员分配耗材后可在此签字';
            placeholder.style.display = '';
            document.getElementById('signTriggerSub').style.display = 'none';
            clearSavedWrap.classList.add('hidden');
        }

        lastCanSign = data.can_sign;

        // 审批员查看前或被退回后可修改；其余状态锁定申请字段
        const canEdit = data.status === 'submitted' || data.status === 'returned';
        submitted = !canEdit;
        resubmitMode = canEdit;
        setEditable(canEdit);

        const submitBtn = document.getElementById('btnSubmit');
        if (data.status === 'submitted') {
            submitBtn.textContent = '保存修改';
        } else if (data.status === 'returned') {
            submitBtn.textContent = '重新提交';
        }
        submitBtn.style.display = canEdit ? '' : 'none';

        const returnHint = document.getElementById('returnHint');
        if (data.status === 'submitted') {
            returnHint.textContent = '审批员查看前可修改，查看后将锁定';
            returnHint.classList.remove('hidden');
        } else if (data.status === 'returned') {
            returnHint.textContent = data.review_note
                ? ('管理员退回意见：' + data.review_note + '。请修改后重新提交。')
                : '管理员已退回，请修改后重新提交。';
            returnHint.classList.remove('hidden');
        } else if (data.status === 'assigned' && data.review_note) {
            returnHint.textContent = '管理员退回：' + data.review_note + '。请重新签字。';
            returnHint.classList.remove('hidden');
        } else {
            returnHint.classList.add('hidden');
        }
    }

    document.getElementById('btnRefresh').addEventListener('click', async function () {
        await refresh();
        GF.toast('已刷新');
    });

    document.getElementById('btnAgain').addEventListener('click', function () {
        current = null;
        lastCanSign = false;
        form.reset();
        unlockForm();
        renderList();
        document.getElementById('assignedConsumable').value = '';
        document.getElementById('assignedQuantity').value = '';
        document.getElementById('assignedNote').value = '';
        document.getElementById('signedImage').classList.add('hidden');
        document.getElementById('signedAt').textContent = '';
        document.getElementById('clearSavedWrap').classList.add('hidden');
        document.getElementById('signState').textContent = '等待管理员分配耗材';
        document.getElementById('signPlaceholder').textContent = '点击此处手写签名';
    });

    document.getElementById('btnClearSaved').addEventListener('click', async function () {
        if (!current) { return; }

        const btn = this;
        btn.disabled = true;

        const res = await GF.post(
            '/m/consumable-request-form/' + current.form_id + '/clear-signature?t=' + encodeURIComponent(current.token),
            {}
        );

        btn.disabled = false;

        if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }

        document.getElementById('signPlaceholder').textContent = '点击此处手写签名';
        GF.toast(res.data.message || '签名已清除');
        await refresh();
    });

    function renderList() {
        const items = GF.formsOfKind(STORE_KIND);
        const card = document.getElementById('myFormsCard');
        const box = document.getElementById('myFormsList');

        if (!items.length) {
            card.style.display = '';
            box.innerHTML = '<div class="hint">本机暂无记录，可用下方「单号 + 工号」找回。</div>';
            return;
        }

        card.style.display = '';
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

        if (entry.payload) {
            document.getElementById('department').value = entry.payload.department || '';
            document.getElementById('applicantName').value = entry.payload.applicant_name || '';
            document.getElementById('employeeNumber').value = entry.payload.employee_number || '';
            document.getElementById('phone').value = entry.payload.phone || '';
            document.getElementById('officeLocation').value = entry.payload.office_location || '';
            document.getElementById('requestedQuantity').value = entry.payload.requested_quantity || 1;
            document.getElementById('recycleQuantity').value = entry.payload.recycle_quantity || 0;

            if (entry.payload.requested_category_id) {
                categorySelect.value = String(entry.payload.requested_category_id);
            }
        }

        lockForm();
        document.getElementById('statusFormNo').textContent = entry.form_no || '';
        document.getElementById('statusLabel').textContent = entry.status_label || '已提交';
        renderList();
        refresh();
    }

    document.getElementById('btnFindRecord').addEventListener('click', async function () {
        const formNo = document.getElementById('findFormNo').value.trim();
        const empNo = document.getElementById('findEmpNo').value.trim();
        const box = document.getElementById('findResults');

        if (!formNo && !empNo) { GF.toast('请填写工号（单号可选）'); return; }

        const res = await GF.get(withKey('/m/consumable-find-record?form_no=' + encodeURIComponent(formNo) + '&employee_number=' + encodeURIComponent(empNo)));

        if (!res.ok) { GF.toast(GF.errorMessage(res)); return; }

        if (res.data.rows) {
            const rows = res.data.rows;

            if (!rows.length) {
                box.innerHTML = '';
                GF.toast('该工号暂无耗材申请单据');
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
