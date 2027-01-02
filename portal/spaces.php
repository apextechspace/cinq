<?php
function spaceSchedule():array {
    $spaces=json_decode(file_get_contents(__DIR__.'/../spaces.json'),true,512,JSON_THROW_ON_ERROR);
    foreach(run('SELECT space_key,allocated FROM cq_allocations') as $r){
        $k=$r['space_key'];
        if(isset($spaces[$k])&&$k!=='garden')$spaces[$k][3]=(bool)$r['allocated'];
    }
    return $spaces;
}
function remainingArea(array $spaces,string $floor):int {
    $area=0;
    foreach($spaces as [$level,$name,$size,$taken]){
        if($floor===$level&&!$taken)$area+=$size;
    }
    return $area;
}
