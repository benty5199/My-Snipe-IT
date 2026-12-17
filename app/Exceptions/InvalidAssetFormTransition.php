<?php

namespace App\Exceptions;

use Exception;

/**
 * 资产申请/退还表单状态机非法流转异常。
 *
 * 由 app/Actions/AssetRequestForm/* 与 app/Actions/AssetReturnForm/* 中的
 * 状态机 Action 抛出：当前状态不允许目标流转（如已发放再退回）。
 * 终态（approved / rejected）不可逆。
 * 携带表单类型、ID 与前后状态，便于控制器映射为 409。
 */
class InvalidAssetFormTransition extends Exception
{
    public function __construct(
        public readonly string $formType,
        public readonly int $formId,
        public readonly string $from,
        public readonly string $to,
    ) {
        parent::__construct("Cannot transition {$formType} #{$formId} from {$from} to {$to}.");
    }
}
