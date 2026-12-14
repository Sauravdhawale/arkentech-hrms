<?php
if (($user['role']??'')==='super_admin' && $installed) {
    fnav('hr_services','HR services');
}
