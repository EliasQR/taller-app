<?php
declare(strict_types=1);
namespace TallerApp\Dashboard;
use PDO;
final class DashboardRepository {
 public static function data(PDO $db): array {
  $scalar = static fn(string $sql): int => (int)$db->query($sql)->fetchColumn();
  $stats=['clients'=>$scalar('SELECT COUNT(*) FROM clients'),'open_orders'=>$scalar("SELECT COUNT(*) FROM work_orders w JOIN work_order_statuses s ON s.id=w.status_id WHERE s.code NOT IN ('delivered','cancelled')"),'today_appointments'=>$scalar('SELECT COUNT(*) FROM appointments WHERE DATE(scheduled_at)=CURDATE()'),'low_stock'=>$scalar('SELECT COUNT(*) FROM parts WHERE current_stock <= minimum_stock')];
  $appointments=$db->query("SELECT a.scheduled_at, CONCAT(c.first_name, ' ', c.last_name) client, CONCAT_WS(' ',v.make,v.model) vehicle,v.registration_plate,s.name status,s.code status_code FROM appointments a JOIN clients c ON c.id=a.client_id JOIN vehicles v ON v.id=a.vehicle_id JOIN appointment_statuses s ON s.id=a.status_id WHERE a.scheduled_at >= NOW() AND s.code NOT IN ('cancelled','no_show') ORDER BY a.scheduled_at LIMIT 6")->fetchAll();
  $statuses=$db->query("SELECT s.code,s.name,COUNT(w.id) total FROM work_order_statuses s LEFT JOIN work_orders w ON w.status_id=s.id WHERE s.code NOT IN ('delivered','cancelled') GROUP BY s.id,s.code,s.name ORDER BY s.display_order")->fetchAll();
  $alerts=$db->query('SELECT name,reference_code,current_stock,minimum_stock FROM parts WHERE current_stock <= minimum_stock ORDER BY current_stock ASC,name ASC LIMIT 6')->fetchAll();
  return compact('stats','appointments','statuses','alerts');
 }
}
