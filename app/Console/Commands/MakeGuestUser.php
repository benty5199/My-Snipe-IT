<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 访客扫码表单 G-2：创建/重置访客账号。
 *
 * 该账号只作为扫码表单的「提交人」载体，密码随机且 activated=0，无法交互登录。
 */
class MakeGuestUser extends Command
{
    protected $signature = 'arf:make-guest
                            {--username=guest : 访客账号用户名}
                            {--force : 已存在时重置密码与状态}';

    protected $description = '创建或重置访客申请账号（仅用于扫码表单，禁止交互登录）';

    public function handle(): int
    {
        $username = (string) $this->option('username');

        if ($username === '') {
            $this->error('用户名不能为空');

            return self::FAILURE;
        }

        $user = User::where('username', $username)->first();

        if ($user && ! $this->option('force')) {
            $this->warn("账号 {$username} 已存在（id={$user->id}），如需重置请加 --force");

            return self::SUCCESS;
        }

        $password = Str::random(32);

        if (! $user) {
            $user = new User;
            $user->username = $username;
        }

        $user->first_name = $user->first_name ?: '访客';
        $user->last_name = $user->last_name ?: '申请';
        $user->email = $user->email ?: $username.'@'.config('arf.guest_email_domain', 'arf.local');
        $user->password = Hash::make($password);
        $user->activated = 0;
        $user->show_in_list = 0;
        $user->save();

        $this->info("访客账号已就绪：{$username}（id={$user->id}，activated=0，密码随机不公开）");

        return self::SUCCESS;
    }
}
