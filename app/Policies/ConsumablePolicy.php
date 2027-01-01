<?php

namespace App\Policies;

use App\Models\User;

class ConsumablePolicy extends CheckoutablePermissionsPolicy
{
    protected function columnName()
    {
        return 'consumables';
    }

    /**
     * 耗材签出仅限超级用户与管理员。
     *
     * 耗材库存列表已不再提供行内「签出/归还」入口，能力本身保留在
     * 路由与控制器上，但不对普通用户开放。
     */
    public function checkout(User $user, $item = null)
    {
        return $user->isSuperUser() || $user->isAdmin();
    }

    /**
     * 耗材归还（签入）仅限超级用户与管理员，口径同 checkout。
     */
    public function checkin(User $user, $item = null)
    {
        return $user->isSuperUser() || $user->isAdmin();
    }

    public function files(User $user, $item = null)
    {
        return $user->hasAccess($this->columnName().'.files');
    }
}
