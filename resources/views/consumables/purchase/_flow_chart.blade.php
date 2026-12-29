{{--
    耗材采购申请流程图（SVG，零外部依赖）。

    节点与连线坐标集中在本文件内维护：改文案 / 增删节点只动本文件。
    配色按角色区分：蓝=耗材管理员，橙=主管领导，黄=退回，红=差异，绿=完成，灰=驳回。
--}}
<svg viewBox="0 0 820 1080" xmlns="http://www.w3.org/2000/svg"
     style="width:100%;height:auto;display:block;font-family:'Microsoft YaHei','PingFang SC',Helvetica,Arial,sans-serif;"
     role="img" aria-label="耗材采购申请流程图">
    <defs>
        <marker id="flow-arrow" viewBox="0 0 10 10" refX="9" refY="5"
                markerWidth="8" markerHeight="8" orient="auto-start-reverse">
            <path d="M0,0 L10,5 L0,10 z" fill="#666"/>
        </marker>
        <marker id="flow-arrow-red" viewBox="0 0 10 10" refX="9" refY="5"
                markerWidth="8" markerHeight="8" orient="auto-start-reverse">
            <path d="M0,0 L10,5 L0,10 z" fill="#c0392b"/>
        </marker>
        <marker id="flow-arrow-yellow" viewBox="0 0 10 10" refX="9" refY="5"
                markerWidth="8" markerHeight="8" orient="auto-start-reverse">
            <path d="M0,0 L10,5 L0,10 z" fill="#b7950b"/>
        </marker>
    </defs>

    {{-- 图例 --}}
    <g font-size="12" fill="#555">
        <rect x="10" y="8" width="16" height="12" rx="3" fill="#e8f1fb" stroke="#4a90d9"/>
        <text x="32" y="18">耗材管理员</text>
        <rect x="130" y="8" width="16" height="12" rx="3" fill="#fbeede" stroke="#e08a3c"/>
        <text x="152" y="18">主管领导</text>
        <rect x="250" y="8" width="16" height="12" rx="3" fill="#d4edda" stroke="#28a745"/>
        <text x="272" y="18">终态</text>
        <text x="700" y="18" text-anchor="end" fill="#999">循环表示分批 / 重审</text>
    </g>

    {{-- ===================== 节点 ===================== --}}

    {{-- N1 提交申请（耗材管理员）--}}
    <g>
        <rect x="250" y="40" width="320" height="64" rx="8" fill="#e8f1fb" stroke="#4a90d9" stroke-width="1.5"/>
        <text x="410" y="62" text-anchor="middle" font-size="12" font-weight="bold" fill="#2c6fb0">耗材管理员</text>
        <text x="410" y="82" text-anchor="middle" font-size="13" fill="#333">① 填写采购申请单（明细 + 补充说明）</text>
        <text x="410" y="98" text-anchor="middle" font-size="13" fill="#333">并提交</text>
    </g>

    {{-- D1 主管审批（主管领导，菱形）--}}
    <g>
        <polygon points="410,135 548,195 410,255 272,195" fill="#fbeede" stroke="#e08a3c" stroke-width="1.5"/>
        <text x="410" y="188" text-anchor="middle" font-size="12" font-weight="bold" fill="#b5651d">主管领导</text>
        <text x="410" y="208" text-anchor="middle" font-size="13" fill="#333">② 审批并电子签字</text>
    </g>

    {{-- 驳回：终态（灰）--}}
    <g>
        <rect x="565" y="170" width="190" height="50" rx="25" fill="#eeeeee" stroke="#999" stroke-width="1.5"/>
        <text x="660" y="192" text-anchor="middle" font-size="13" font-weight="bold" fill="#555">已驳回</text>
        <text x="660" y="210" text-anchor="middle" font-size="11" fill="#888">流程结束</text>
    </g>

    {{-- 退回：耗材管理员修改重提（黄）--}}
    <g>
        <rect x="45" y="167" width="210" height="56" rx="8" fill="#fcf3cd" stroke="#d4ac0d" stroke-width="1.5"/>
        <text x="150" y="188" text-anchor="middle" font-size="12" font-weight="bold" fill="#7d6608">退回</text>
        <text x="150" y="206" text-anchor="middle" font-size="12" fill="#333">耗材管理员修改后</text>
        <text x="150" y="221" text-anchor="middle" font-size="12" fill="#333">重新提交</text>
    </g>

    {{-- N2 打印发供应商（耗材管理员）--}}
    <g>
        <rect x="250" y="300" width="320" height="60" rx="8" fill="#e8f1fb" stroke="#4a90d9" stroke-width="1.5"/>
        <text x="410" y="322" text-anchor="middle" font-size="12" font-weight="bold" fill="#2c6fb0">耗材管理员</text>
        <text x="410" y="342" text-anchor="middle" font-size="13" fill="#333">③ 打印采购单，人工发给供应商</text>
        <text x="410" y="357" text-anchor="middle" font-size="11" fill="#888">（不自动发邮件）</text>
    </g>

    {{-- N3 分批到货登记（耗材管理员）--}}
    <g>
        <rect x="250" y="420" width="320" height="64" rx="8" fill="#e8f1fb" stroke="#4a90d9" stroke-width="1.5"/>
        <text x="410" y="442" text-anchor="middle" font-size="12" font-weight="bold" fill="#2c6fb0">耗材管理员</text>
        <text x="410" y="462" text-anchor="middle" font-size="13" fill="#333">④ 分批到货：登记本次实际入库量</text>
        <text x="410" y="478" text-anchor="middle" font-size="13" fill="#333">+ 收货人电子签字，提交入库申请</text>
    </g>

    {{-- D2 审批入库（主管领导，菱形）--}}
    <g>
        <polygon points="410,525 548,585 410,645 272,585" fill="#fbeede" stroke="#e08a3c" stroke-width="1.5"/>
        <text x="410" y="578" text-anchor="middle" font-size="12" font-weight="bold" fill="#b5651d">主管领导</text>
        <text x="410" y="598" text-anchor="middle" font-size="13" fill="#333">⑤ 审批入库</text>
    </g>

    {{-- 差异：要货量≠本次入库量，分两种情况处理（红）--}}
    <g>
        <rect x="565" y="535" width="230" height="100" rx="8" fill="#f8d7da" stroke="#c0392b" stroke-width="1.5"/>
        <text x="680" y="558" text-anchor="middle" font-size="12" font-weight="bold" fill="#922b21">有差异（两种处理）</text>
        <line x1="580" y1="568" x2="780" y2="568" stroke="#c0392b" stroke-width="0.8"/>
        <text x="680" y="590" text-anchor="middle" font-size="12" fill="#333">① 主管签字确认 → 按实际量完结</text>
        <text x="680" y="618" text-anchor="middle" font-size="12" fill="#333">② 退回 → 修改重提</text>
    </g>

    {{-- N4 本行入库完成（系统/库存）--}}
    <g>
        <rect x="250" y="690" width="320" height="60" rx="8" fill="#eef9f0" stroke="#28a745" stroke-width="1.5"/>
        <text x="410" y="712" text-anchor="middle" font-size="12" font-weight="bold" fill="#1e7e34">系统</text>
        <text x="410" y="732" text-anchor="middle" font-size="13" fill="#333">⑥ 本行入库完成（库存自动累加）</text>
        <text x="410" y="747" text-anchor="middle" font-size="11" fill="#888">该行完结，不再补差额</text>
    </g>

    {{-- D3 所有行是否完结（菱形）--}}
    <g>
        <polygon points="410,790 548,850 410,910 272,850" fill="#f4f4f4" stroke="#888" stroke-width="1.5"/>
        <text x="410" y="845" text-anchor="middle" font-size="13" font-weight="bold" fill="#333">所有明细行</text>
        <text x="410" y="865" text-anchor="middle" font-size="13" font-weight="bold" fill="#333">是否完结？</text>
    </g>

    {{-- N5 已完成：终态（绿）--}}
    <g>
        <rect x="315" y="945" width="190" height="50" rx="25" fill="#d4edda" stroke="#28a745" stroke-width="1.5"/>
        <text x="410" y="967" text-anchor="middle" font-size="13" font-weight="bold" fill="#1e7e34">已完成</text>
        <text x="410" y="985" text-anchor="middle" font-size="11" fill="#1e7e34">主单结束</text>
    </g>

    {{-- ===================== 连线 ===================== --}}

    {{-- N1 → D1 提交 --}}
    <line x1="410" y1="104" x2="410" y2="133" stroke="#666" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="418" y="122" font-size="11" fill="#666">提交</text>

    {{-- D1 → 驳回 --}}
    <line x1="548" y1="195" x2="563" y2="195" stroke="#999" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="555" y="188" text-anchor="middle" font-size="11" fill="#888">驳回</text>

    {{-- D1 → 退回 --}}
    <line x1="272" y1="195" x2="257" y2="195" stroke="#b7950b" stroke-width="1.5" marker-end="url(#flow-arrow-yellow)"/>
    <text x="264" y="188" text-anchor="middle" font-size="11" fill="#7d6608">退回</text>

    {{-- 退回 → N1 循环（修改重提）--}}
    <path d="M150,167 C 150,25 250,25 250,40" fill="none" stroke="#b7950b" stroke-width="1.5"
          stroke-dasharray="5,4" marker-end="url(#flow-arrow-yellow)"/>
    <text x="115" y="70" font-size="11" fill="#7d6608">修改后重新提交</text>

    {{-- D1 → N2 通过 --}}
    <line x1="410" y1="255" x2="410" y2="298" stroke="#666" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="418" y="280" font-size="11" fill="#666">通过</text>

    {{-- N2 → N3 --}}
    <line x1="410" y1="360" x2="410" y2="418" stroke="#666" stroke-width="1.5" marker-end="url(#flow-arrow)"/>

    {{-- N3 → D2 提交入库申请 --}}
    <line x1="410" y1="484" x2="410" y2="523" stroke="#666" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="418" y="508" font-size="11" fill="#666">提交入库申请</text>

    {{-- D2 → 差异 --}}
    <line x1="548" y1="585" x2="565" y2="585" stroke="#c0392b" stroke-width="1.5" marker-end="url(#flow-arrow-red)"/>
    <text x="556" y="578" text-anchor="middle" font-size="11" fill="#922b21">要货量≠本次入库量</text>

    {{-- 差异 → N4：情况一，主管签字确认，按实际入库量完结该型号 --}}
    <path d="M680,635 V675 H410 V688" fill="none" stroke="#28a745" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="545" y="668" text-anchor="middle" font-size="11" fill="#1e7e34">签字确认，按实际量完结</text>

    {{-- 差异 → N3：情况二，实物数量填写有误，退回修改重提 --}}
    <path d="M680,535 V452 H572" fill="none" stroke="#b7950b" stroke-width="1.5"
          stroke-dasharray="5,4" marker-end="url(#flow-arrow-yellow)"/>
    <text x="695" y="498" font-size="11" fill="#7d6608">退回，修改重提</text>

    {{-- D2 → N4 一致（标签放主竖线左侧，避开右侧绿线标签）--}}
    <line x1="410" y1="645" x2="410" y2="688" stroke="#666" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="404" y="672" text-anchor="end" font-size="11" fill="#666">要货量=本次入库量</text>

    {{-- N4 → D3 --}}
    <line x1="410" y1="750" x2="410" y2="788" stroke="#666" stroke-width="1.5" marker-end="url(#flow-arrow)"/>

    {{-- D3 → N3 循环（否：还有下一批到货）--}}
    <path d="M272,850 H80 V452 H250" fill="none" stroke="#b7950b" stroke-width="1.5"
          stroke-dasharray="5,4" marker-end="url(#flow-arrow-yellow)"/>
    <text x="88" y="656" font-size="11" fill="#7d6608">否：登记下一批到货</text>

    {{-- D3 → N5 是 --}}
    <line x1="410" y1="910" x2="410" y2="943" stroke="#28a745" stroke-width="1.5" marker-end="url(#flow-arrow)"/>
    <text x="418" y="930" font-size="11" fill="#1e7e34">是</text>
</svg>
