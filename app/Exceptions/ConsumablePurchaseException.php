<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * 耗材采购/入库业务规则异常（非状态机流转类）。
 *
 * 例如：没有待审批的入库申请、对已完结行重复入库等。
 * 控制器捕获后转为友好的重定向提示。
 */
class ConsumablePurchaseException extends RuntimeException {}
