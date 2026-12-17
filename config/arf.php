<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 访客扫码表单
    |--------------------------------------------------------------------------
    |
    | guest_email_domain: 未匹配员工自动建号时所使用的邮箱域名。
    | qr_ttl_days       : 二维码默认有效期（天），可在生成时按批次覆盖。
    |
    */

    'guest_email_domain' => env('ARF_GUEST_EMAIL_DOMAIN', 'arf.local'),

    'guest_username' => env('ARF_GUEST_USERNAME', 'guest'),

    'qr_ttl_days' => env('ARF_QR_TTL_DAYS', 30),

];
