<script nonce="{{ csrf_token() }}">
$(function () {
    var rowIdx = 0;
    var $tbody = $('#items-tbody');

    function esc(text) { return $('<div>').text(text == null ? '' : String(text)).html(); }

    function initSelect2($sel) {
        $sel.select2({
            width: '100%',
            placeholder: '搜索并选择耗材',
            allowClear: false,
            minimumInputLength: 0,
            ajax: {
                url: '{{ url('/api/v1/consumables/selectlist') }}',
                dataType: 'json',
                delay: 250,
                cache: true,
                // 与项目标准 js-data-ajax 保持一致：带上这两个头，Laravel 才会
                // 把请求识别为 AJAX 并返回 JSON（否则未认证/重定向会返回 HTML，select2 显示空）。
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: function (params) {
                    return { search: params.term || '', page: params.page || 1 };
                },
                processResults: function (data) {
                    return {
                        results: data.results || [],
                        pagination: { more: !!(data.pagination && data.pagination.more) }
                    };
                }
            }
        });

        // 选中耗材后，用结果里的 category 自动回填本行「分类」列（无分类则显示 —）。
        $sel.on('select2:select', function (e) {
            var data = (e.params && e.params.data) || {};
            var cat = data.category ? String(data.category) : '';
            $(this).closest('tr').find('.row-category').text(cat || '—');
        });
    }

    function renumber() {
        $tbody.find('tr').each(function (i) { $(this).find('.row-index').text(i + 1); });
    }

    function addRow(consumableId, consumableName, categoryName, qty) {
        rowIdx++;
        var idx = rowIdx;
        var optionHtml = consumableId
            ? '<option value="' + consumableId + '" selected>' + esc(consumableName) + '</option>'
            : '';
        var $tr = $(
            '<tr data-idx="' + idx + '">' +
                '<td class="row-index"></td>' +
                '<td><select class="form-control consumable-picker" name="items[' + idx + '][consumable_id]" required>' + optionHtml + '</select></td>' +
                '<td class="row-category">' + (categoryName ? esc(categoryName) : '—') + '</td>' +
                '<td><input type="number" class="form-control" name="items[' + idx + '][requested_qty]" min="1" max="65535" value="' + (qty || 1) + '" required></td>' +
                '<td><button type="button" class="btn btn-xs btn-danger remove-row"><i class="fa fa-trash"></i></button></td>' +
            '</tr>'
        );
        $tbody.append($tr);
        initSelect2($tr.find('.consumable-picker'));
        renumber();
    }

    $('#add-row').on('click', function () { addRow(); });

    $tbody.on('click', '.remove-row', function () {
        $(this).closest('tr').remove();
        renumber();
    });

    // 库存预警「加入申请」（仅创建页有该按钮；编辑页无元素，绑定为空操作）。
    $('.add-from-stock').on('click', function () {
        var $b = $(this);
        addRow($b.data('id'), $b.data('name'), $b.data('category'), $b.data('qty'));
        $('html,body').animate({ scrollTop: $('#purchase-form').offset().top - 60 }, 200);
    });

    // 初始化行：编辑页预填已有明细，否则默认添加一行空白行。
    var existing = document.getElementById('existing-items');
    if (existing) {
        try {
            var rows = JSON.parse(existing.textContent || '[]');
            rows.forEach(function (r) { addRow(r.id, r.name, r.category, r.qty); });
        } catch (e) { addRow(); }
    } else {
        addRow();
    }

    $('#purchase-form').on('submit', function (e) {
        if ($tbody.find('tr').length === 0) {
            e.preventDefault();
            alert('请至少添加一行耗材明细。');
            return;
        }
        var ok = true;
        $tbody.find('tr').each(function () {
            if (!$(this).find('.consumable-picker').val()) { ok = false; }
        });
        if (!ok) {
            e.preventDefault();
            alert('每行都必须选择耗材。');
        }
    });
});
</script>
