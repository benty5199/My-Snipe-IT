<?php

namespace Tests\Unit\Helpers;

use App\Helpers\Helper;
use Tests\TestCase;

/**
 * 验证审批详情页「返回列表」统一解析逻辑 Helper::resolveReturnTo。
 *
 * 该方法同时支持「命名路由」与「同源完整 URL」，并对外部 URL 做防开放重定向回退。
 * 这是修复「从审批中心进入详情后返回列表回退到导航条一级目录」的核心。
 */
class HelperResolveReturnToTest extends TestCase
{
    public function test_named_route_resolves_to_route_url(): void
    {
        $result = Helper::resolveReturnTo('approvals.consumables', 'consumables.records');

        $this->assertSame(route('approvals.consumables'), $result);
    }

    public function test_same_origin_full_url_is_returned_as_is(): void
    {
        $url = url('/consumables/records?tab=purchase');

        $this->assertSame($url, Helper::resolveReturnTo($url, 'consumables.records'));
    }

    public function test_external_url_falls_back_to_named_route(): void
    {
        $result = Helper::resolveReturnTo('https://evil.example.com/phish', 'consumables.records');

        $this->assertSame(route('consumables.records'), $result);
    }

    public function test_null_falls_back(): void
    {
        $this->assertSame(route('consumables.records'), Helper::resolveReturnTo(null, 'consumables.records'));
    }

    public function test_empty_string_falls_back(): void
    {
        $this->assertSame(route('consumables.records'), Helper::resolveReturnTo('', 'consumables.records'));
    }

    public function test_unknown_route_name_falls_back(): void
    {
        $this->assertSame(route('assets.records'), Helper::resolveReturnTo('no.such.route', 'assets.records'));
    }

    public function test_fallback_passes_route_params(): void
    {
        $result = Helper::resolveReturnTo(null, 'assets.records', ['tab' => 'returns']);

        $this->assertSame(route('assets.records', ['tab' => 'returns']), $result);
    }

    public function test_return_to_query_passes_through_named_route(): void
    {
        $this->assertSame('?return_to='.urlencode('approvals.consumables'), Helper::returnToQuery('approvals.consumables'));
    }

    public function test_return_to_query_passes_through_same_origin_url(): void
    {
        $url = url('/consumables/records');
        $this->assertSame('?return_to='.urlencode($url), Helper::returnToQuery($url));
    }

    public function test_return_to_query_discards_foreign_url(): void
    {
        $this->assertSame('', Helper::returnToQuery('https://evil.example.com/phish'));
    }

    public function test_return_to_query_discards_empty_and_unknown_route(): void
    {
        $this->assertSame('', Helper::returnToQuery(null));
        $this->assertSame('', Helper::returnToQuery(''));
        $this->assertSame('', Helper::returnToQuery('no.such.route'));
    }
}
