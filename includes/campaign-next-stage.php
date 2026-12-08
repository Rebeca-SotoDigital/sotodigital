<?php
function campaign_weekly_report(PDO $db, ?int $now=null): array {
    $date=new DateTimeImmutable('@'.($now??time()));$start=$date->modify('monday this week')->setTime(0,0);$end=$start->modify('+7 days');
    $stmt=$db->prepare('SELECT service,payload,attribution,admin_sent,confirmation_sent,brevo_synced FROM leads WHERE created_at>=? AND created_at<?');$stmt->execute([$start->format('c'),$end->format('c')]);
    $groups=[];
    foreach($stmt as $row){$data=json_decode($row['payload'],true);$attr=json_decode($row['attribution'],true);$campaign=(string)($attr['utm_campaign']??'');
        $campaign=$campaign===''?'sin-campana':(preg_match('/^[0-9]{1,30}$/',$campaign)?$campaign:'camp_'.substr(hash('sha256',$campaign),0,12));
        $category=campaign_stored_score($data)['category'];$state=$row['admin_sent']&&$row['confirmation_sent']&&$row['brevo_synced']?'procesado':'pendiente';
        $key=$row['service'].'|'.$campaign.'|'.$category.'|'.$state;
        if(!isset($groups[$key]))$groups[$key]=['service'=>$row['service'],'campaign'=>$campaign,'category'=>$category,'state'=>$state,'leads'=>0];$groups[$key]['leads']++;
    }
    return ['from'=>$start->format('Y-m-d'),'to_exclusive'=>$end->format('Y-m-d'),'groups'=>array_values($groups)];
}
