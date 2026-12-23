<?php
/** Server-rendered labels keep the selected language on every page load. */
function continuous_plain(string $es,string $en,string $fr):string {
    return match(app_locale()){'es'=>$es,'fr'=>$fr,default=>$en};
}
function continuous_ui(string $es,string $en,string $fr):string {
    return '<span data-locale-source="'.e($es).'">'.e(continuous_plain($es,$en,$fr)).'</span>';
}
