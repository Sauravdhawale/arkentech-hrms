<?php
// An alert narrows an authorised list. It never supplies the ID to a decision.
function admin_request_url(string $kind, int $id=0):string {
    [$route,$anchor]=match($kind) {
        'leave'=>['leaves','leave-requests'],
        'regularisation'=>['attendance_requests','employee-requests'],
        'helpdesk'=>['helpdesk','helpdesk-requests']
    };
    $query=['page'=>$route,'status'=>'Pending'];
    if($id>0)$query['focus_request']=$id;
    return '?'.http_build_query($query).'#'.$anchor;
}
function admin_requested_id():int {
    if(!isset($_GET['focus_request']))return 0;
    $id=filter_var($_GET['focus_request'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    return $id===false?-1:$id;
}
function admin_review_notice(string $kind,int $id,bool $found):void {
    if(!$id)return;
    $label=$found?'Reviewing request #'.$id:'This request is no longer pending or is unavailable.';
    echo '<div class="review-context" role="status"><strong>'.h($label).'</strong><a class="link" href="'.h(admin_request_url($kind)).'">All pending requests</a></div>';
}
