<?php
function ensureTicketSchema(): void {
 static $ready=false; if($ready)return;
 $pdo=db();
 try { $pdo->query("SELECT id FROM ap_tickets LIMIT 0"); $pdo->query("SELECT id FROM ap_ticket_messages LIMIT 0"); } catch (PDOException $e) {
 $pdo->exec("CREATE TABLE IF NOT EXISTS ap_tickets (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,username VARCHAR(190) NOT NULL,subject VARCHAR(150) NOT NULL,category VARCHAR(20) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'open',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(user_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec('CREATE TABLE IF NOT EXISTS ap_ticket_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ticket_id BIGINT UNSIGNED NOT NULL,author VARCHAR(10) NOT NULL,body TEXT NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(ticket_id),FOREIGN KEY(ticket_id) REFERENCES ap_tickets(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
 }
 $ready=true;
}
