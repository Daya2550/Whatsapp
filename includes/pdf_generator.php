<?php
/**
 * PDF Generation Helper Functions
 * WhatsApp Marketing Platform
 */

// Optional: include composer's autoloader if available
@include_once __DIR__ . '/../vendor/autoload.php';

class PDFGenerator {
    
    /**
     * Generate PDF for subscriptions data
     */
    public static function generateSubscriptionsPDF($subscriptions, $filename = null) {
        if (!$filename) {
            $filename = 'subscriptions_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Subscriptions Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Sender Name</th><th>Plan</th><th>Amount (₹)</th><th>Status</th><th>Created</th></tr>';
            foreach ($subscriptions as $subscription) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string)$subscription['id']) . '</td>';
                $sender_name = isset($subscription['sender_name']) && $subscription['sender_name'] !== '' ? $subscription['sender_name'] : '—';
                echo '<td>' . htmlspecialchars((string)$sender_name) . '</td>';
                echo '<td>' . htmlspecialchars((string)$subscription['plan_name']) . '</td>';
                echo '<td>₹' . number_format((float)$subscription['amount'], 2) . '</td>';
                echo '<td>' . htmlspecialchars(ucfirst((string)$subscription['verification_status'])) . '</td>';
                echo '<td>' . htmlspecialchars(date('M j, Y', strtotime((string)$subscription['created_at']))) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Admin');
        $pdf->SetTitle('Subscriptions Report');
        $pdf->SetSubject('Subscriptions Data Export');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Subscriptions Report', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(20, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Sender Name', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Plan', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Amount (₹)', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Status', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Created', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 9);
        foreach ($subscriptions as $subscription) {
            $sender_name = isset($subscription['sender_name']) && $subscription['sender_name'] !== '' ? $subscription['sender_name'] : '—';
            $pdf->Cell(20, 8, $subscription['id'], 1, 0, 'C');
            $pdf->Cell(50, 8, $sender_name, 1, 0, 'L');
            $pdf->Cell(40, 8, $subscription['plan_name'], 1, 0, 'L');
            $pdf->Cell(30, 8, '₹' . number_format($subscription['amount'], 2), 1, 0, 'R');
            $pdf->Cell(30, 8, ucfirst($subscription['verification_status']), 1, 0, 'C');
            $pdf->Cell(30, 8, date('M j, Y', strtotime($subscription['created_at'])), 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }
    
    /**
     * Generate PDF for messages data
     */
    public static function generateMessagesPDF($messages, $filename = null) {
        if (!$filename) {
            $filename = 'messages_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Messages Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Sender</th><th>Type</th><th>Content</th><th>Status</th><th>Created</th></tr>';
            foreach ($messages as $message) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string)$message['id']) . '</td>';
                $sender_name = isset($message['sender_name']) ? $message['sender_name'] : 'Current User';
                echo '<td>' . htmlspecialchars(substr((string)$sender_name, 0, 20)) . '</td>';
                echo '<td>' . htmlspecialchars(ucfirst((string)$message['message_type'])) . '</td>';
                $content = substr((string)$message['content'], 0, 40) . '...';
                echo '<td>' . htmlspecialchars($content) . '</td>';
                echo '<td>' . htmlspecialchars(ucfirst((string)$message['status'])) . '</td>';
                echo '<td>' . htmlspecialchars(date('M j, Y', strtotime((string)$message['created_at']))) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Admin');
        $pdf->SetTitle('Messages Report');
        $pdf->SetSubject('Messages Data Export');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Messages Report', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Sender', 1, 0, 'C');
        $pdf->Cell(20, 8, 'Type', 1, 0, 'C');
        $pdf->Cell(60, 8, 'Content Preview', 1, 0, 'C');
        $pdf->Cell(20, 8, 'Status', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Created', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 8);
        foreach ($messages as $message) {
            $pdf->Cell(15, 8, $message['id'], 1, 0, 'C');
            $sender_name = isset($message['sender_name']) ? $message['sender_name'] : 'Current User';
            $pdf->Cell(40, 8, substr($sender_name, 0, 20), 1, 0, 'L');
            $pdf->Cell(20, 8, ucfirst($message['message_type']), 1, 0, 'C');
            $pdf->Cell(60, 8, substr($message['content'], 0, 40) . '...', 1, 0, 'L');
            $pdf->Cell(20, 8, ucfirst($message['status']), 1, 0, 'C');
            $pdf->Cell(25, 8, date('M j, Y', strtotime($message['created_at'])), 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }
    
    /**
     * Generate PDF for activity logs
     */
    public static function generateActivityLogsPDF($logs, $filename = null) {
        if (!$filename) {
            $filename = 'activity_logs_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Activity Logs Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>User</th><th>Action</th><th>Details</th><th>Date/Time</th></tr>';
            foreach ($logs as $log) {
                $user = $log['sender_name'] ?: ($log['admin_name'] ?: 'System');
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string)$log['id']) . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$user, 0, 20)) . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$log['action'], 0, 30)) . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$log['details'], 0, 40) . '...') . '</td>';
                echo '<td>' . htmlspecialchars(date('M j, H:i', strtotime((string)$log['created_at']))) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Admin');
        $pdf->SetTitle('Activity Logs Report');
        $pdf->SetSubject('Activity Logs Data Export');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Activity Logs Report', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'User', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Action', 1, 0, 'C');
        $pdf->Cell(60, 8, 'Details', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Date/Time', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 8);
        foreach ($logs as $log) {
            $user = $log['sender_name'] ?: $log['admin_name'] ?: 'System';
            $pdf->Cell(15, 8, $log['id'], 1, 0, 'C');
            $pdf->Cell(40, 8, substr($user, 0, 20), 1, 0, 'L');
            $pdf->Cell(50, 8, substr($log['action'], 0, 30), 1, 0, 'L');
            $pdf->Cell(60, 8, substr($log['details'], 0, 40) . '...', 1, 0, 'L');
            $pdf->Cell(25, 8, date('M j, H:i', strtotime($log['created_at'])), 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }
    
    /**
     * Generate PDF for contacts
     */
    public static function generateContactsPDF($contacts, $title = 'Contacts', $filename = null) {
        if (!$filename) {
            $filename = 'contacts_' . date('Y-m-d_H-i-s') . '.pdf';
        }

        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>' . htmlspecialchars($title) . '</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>#</th><th>Name</th><th>Phone</th><th>Email</th><th>Birthday</th><th>Created</th></tr>';
            $rowNum = 1;
            foreach ($contacts as $contact) {
                echo '<tr>';
                echo '<td>' . $rowNum++ . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$contact['name'], 0, 25)) . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$contact['phone_number'], 0, 18)) . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$contact['email'], 0, 30)) . '</td>';
                $birthday = !empty($contact['birthday']) ? date('M j', strtotime((string)$contact['birthday'])) : '-';
                echo '<td>' . htmlspecialchars($birthday) . '</td>';
                $created = isset($contact['created_at']) && $contact['created_at'] ? date('M j, Y', strtotime((string)$contact['created_at'])) : '-';
                echo '<td>' . htmlspecialchars($created) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);

        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Sender');
        $pdf->SetTitle($title);
        $pdf->SetSubject('Contacts Export');

        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);

        // Add a page
        $pdf->AddPage();

        // Header
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, $title, 0, 1, 'C');
        $pdf->Ln(8);

        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(8, 8, '#', 1, 0, 'C');
        $pdf->Cell(45, 8, 'Name', 1, 0, 'C');
        $pdf->Cell(35, 8, 'Phone', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Email', 1, 0, 'C');
        $pdf->Cell(20, 8, 'Birthday', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Created', 1, 1, 'C');

        // Table data
        $pdf->SetFont('helvetica', '', 9);
        $rowNum = 1;
        foreach ($contacts as $contact) {
            $pdf->Cell(8, 8, $rowNum++, 1, 0, 'C');
            $pdf->Cell(45, 8, substr((string)$contact['name'], 0, 25), 1, 0, 'L');
            $pdf->Cell(35, 8, substr((string)$contact['phone_number'], 0, 18), 1, 0, 'L');
            $pdf->Cell(50, 8, substr((string)$contact['email'], 0, 30), 1, 0, 'L');
            $birthday = $contact['birthday'] ? date('M j', strtotime((string)$contact['birthday'])) : '-';
            $pdf->Cell(20, 8, $birthday, 1, 0, 'C');
            $created = isset($contact['created_at']) && $contact['created_at'] ? date('M j, Y', strtotime((string)$contact['created_at'])) : '-';
            $pdf->Cell(30, 8, $created, 1, 1, 'C');
        }

        // Output PDF
        $pdf->Output($filename, 'D');
    }

    /**
     * Generate Excel file for contacts
     */
    public static function generateContactsExcel($contacts, $filename = null) {
        if (!$filename) {
            $filename = 'contacts_' . date('Y-m-d_H-i-s') . '.csv';
        }
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=' . $filename);
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Name', 'Phone Number', 'Email', 'Birthday', 'Classes', 'Notes', 'Created Date']);
        foreach ($contacts as $contact) {
            fputcsv($out, [
                $contact['name'] ?? '',
                $contact['phone_number'] ?? '',
                $contact['email'] ?? '',
                $contact['birthday'] ?? '',
                $contact['classes'] ?? '',
                $contact['notes'] ?? '',
                $contact['created_at'] ?? ''
            ]);
        }
        fclose($out);
    }
    
    /**
     * Generate VCF file for contacts
     */
    public static function generateVCF($contacts, $filename = null) {
        if (!$filename) {
            $filename = 'contacts_' . date('Y-m-d_H-i-s') . '.vcf';
        }
        
        header('Content-Type: text/vcard');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        foreach ($contacts as $contact) {
            echo "BEGIN:VCARD\n";
            echo "VERSION:3.0\n";
            echo "FN:" . $contact['name'] . "\n";
            echo "TEL:" . preg_replace('/[^0-9]/', '', $contact['phone_number']) . "\n";
            if ($contact['email']) {
                echo "EMAIL:" . $contact['email'] . "\n";
            }
            if ($contact['notes']) {
                echo "NOTE:" . $contact['notes'] . "\n";
            }
            echo "END:VCARD\n";
        }
    }
    
    /**
     * Archive logs to PDF monthly
     */
    /**
     * Generate PDF for classes data
     */
    public static function generateClassesPDF($classes, $sender_id) {
        $filename = 'classes_sender_' . $sender_id . '_' . date('Y-m-d_H-i-s') . '.pdf';
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Classes Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Class Name</th><th>Description</th><th>Contact Count</th><th>Created</th></tr>';
            foreach ($classes as $class) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string)$class['id']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$class['class_name']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$class['description']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$class['contact_count']) . '</td>';
                echo '<td>' . htmlspecialchars(date('M j, Y', strtotime((string)$class['created_at']))) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Sender');
        $pdf->SetTitle('Classes Report');
        $pdf->SetSubject('Classes Data Export');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Classes Report', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(20, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(60, 8, 'Class Name', 1, 0, 'C');
        $pdf->Cell(60, 8, 'Description', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Contacts', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Created', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 9);
        foreach ($classes as $class) {
            $pdf->Cell(20, 8, $class['id'], 1, 0, 'C');
            $pdf->Cell(60, 8, $class['class_name'], 1, 0, 'L');
            $pdf->Cell(60, 8, $class['description'], 1, 0, 'L');
            $pdf->Cell(30, 8, $class['contact_count'], 1, 0, 'C');
            $pdf->Cell(30, 8, date('M j, Y', strtotime($class['created_at'])), 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }
    
    /**
     * Generate PDF for senders data
     */
    public static function generateSendersPDF($senders, $filename = null) {
        if (!$filename) {
            $filename = 'senders_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Senders Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Name</th><th>Business</th><th>Email</th><th>Phone</th><th>Status</th><th>Created</th></tr>';
            foreach ($senders as $sender) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string)$sender['id']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$sender['name']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$sender['business_name']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$sender['email']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$sender['phone']) . '</td>';
                echo '<td>' . htmlspecialchars(ucfirst((string)$sender['active_status'])) . '</td>';
                echo '<td>' . htmlspecialchars(date('M j, Y', strtotime((string)$sender['created_at']))) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Admin');
        $pdf->SetTitle('Senders Report');
        $pdf->SetSubject('Senders Data Export');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Senders Report', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Name', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Business', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Email', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Phone', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Status', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Created', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 9);
        foreach ($senders as $sender) {
            $pdf->Cell(15, 8, $sender['id'], 1, 0, 'C');
            $pdf->Cell(40, 8, substr($sender['name'], 0, 25), 1, 0, 'L');
            $pdf->Cell(50, 8, substr($sender['business_name'], 0, 30), 1, 0, 'L');
            $pdf->Cell(50, 8, substr($sender['email'], 0, 30), 1, 0, 'L');
            $pdf->Cell(30, 8, $sender['phone'], 1, 0, 'C');
            $pdf->Cell(25, 8, ucfirst($sender['active_status']), 1, 0, 'C');
            $pdf->Cell(25, 8, date('M j, Y', strtotime($sender['created_at'])), 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }
    
    /**
     * Generate PDF for templates data
     */
    public static function generateTemplatesPDF($templates, $sender_id) {
        $filename = 'templates_sender_' . $sender_id . '_' . date('Y-m-d_H-i-s') . '.pdf';
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Templates Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Template Name</th><th>Type</th><th>Content</th><th>Created</th></tr>';
            foreach ($templates as $template) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string)$template['id']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$template['template_name']) . '</td>';
                echo '<td>' . htmlspecialchars((string)$template['message_type']) . '</td>';
                echo '<td>' . htmlspecialchars(substr((string)$template['content'], 0, 50)) . '...</td>';
                echo '<td>' . htmlspecialchars(date('M j, Y', strtotime((string)$template['created_at']))) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Sender');
        $pdf->SetTitle('Templates Report');
        $pdf->SetSubject('Templates Data Export');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Templates Report', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(20, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Template Name', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Type', 1, 0, 'C');
        $pdf->Cell(70, 8, 'Content', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Created', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 8);
        foreach ($templates as $template) {
            $pdf->Cell(20, 8, $template['id'], 1, 0, 'C');
            $pdf->Cell(50, 8, $template['template_name'], 1, 0, 'L');
            $pdf->Cell(30, 8, $template['message_type'], 1, 0, 'C');
            $pdf->Cell(70, 8, substr($template['content'], 0, 40) . '...', 1, 0, 'L');
            $pdf->Cell(30, 8, date('M j, Y', strtotime($template['created_at'])), 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }
    
    /**
     * Archive messages to PDF for a specific month
     */
    public static function archiveMessagesToPDF($monthYear) {
        global $conn;
        
        $query = "SELECT m.*, s.name as sender_name 
                 FROM messages m 
                 INNER JOIN senders s ON m.sender_id = s.id 
                 WHERE DATE_FORMAT(m.created_at, '%Y-%m') = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$monthYear]);
        $messages = $stmt->fetchAll();
        
        if (empty($messages)) {
            return false;
        }
        
        $filename = "logs/messages_{$monthYear}.pdf";
        $filepath = __DIR__ . '/../' . $filename;
        
        // Create directory if it doesn't exist
        $dir = dirname($filepath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Generate PDF
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            // Fallback: save HTML log if TCPDF not installed
            $htmlFile = __DIR__ . '/../logs/messages_' . $monthYear . '.html';
            if (!is_dir(dirname($htmlFile))) {
                mkdir(dirname($htmlFile), 0755, true);
            }
            $html = '<h2>Messages Log - ' . htmlspecialchars($monthYear) . '</h2><table border="1" cellpadding="5" cellspacing="0">';
            $html .= '<tr><th>ID</th><th>Sender</th><th>Type</th><th>Content</th><th>Status</th><th>Date/Time</th></tr>';
            foreach ($messages as $message) {
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars((string)$message['id']) . '</td>';
                $html .= '<td>' . htmlspecialchars(substr((string)$message['sender_name'], 0, 20)) . '</td>';
                $html .= '<td>' . htmlspecialchars((string)$message['message_type']) . '</td>';
                $html .= '<td>' . htmlspecialchars(substr((string)$message['content'], 0, 50)) . '...</td>';
                $html .= '<td>' . htmlspecialchars((string)$message['status']) . '</td>';
                $html .= '<td>' . htmlspecialchars(date('M j, H:i', strtotime((string)$message['created_at']))) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
            file_put_contents($htmlFile, $html);
            
            // Log path
            $query = "INSERT INTO system_logs (log_type, log_data, month_year, file_path) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                'messages',
                json_encode($messages),
                $monthYear,
                'logs/messages_' . $monthYear . '.html'
            ]);
            return 'logs/messages_' . $monthYear . '.html';
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('System');
        $pdf->SetTitle("Messages Log - {$monthYear}");
        
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, "Messages Log - {$monthYear}", 0, 1, 'C');
        $pdf->Ln(10);
        
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Sender', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Type', 1, 0, 'C');
        $pdf->Cell(60, 8, 'Content', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Status', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Date/Time', 1, 1, 'C');
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($messages as $message) {
            $pdf->Cell(15, 8, $message['id'], 1, 0, 'C');
            $pdf->Cell(40, 8, substr($message['sender_name'], 0, 20), 1, 0, 'L');
            $pdf->Cell(30, 8, $message['message_type'], 1, 0, 'C');
            $pdf->Cell(60, 8, substr($message['content'], 0, 40) . '...', 1, 0, 'L');
            $pdf->Cell(25, 8, $message['status'], 1, 0, 'C');
            $pdf->Cell(25, 8, date('M j, H:i', strtotime($message['created_at'])), 1, 1, 'C');
        }
        
        $pdf->Output($filepath, 'F');
        
        // Save to system_logs table
        $query = "INSERT INTO system_logs (log_type, log_data, month_year, file_path) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            'messages',
            json_encode($messages),
            $monthYear,
            $filename
        ]);
        
        return $filename;
    }
    
    /**
     * Archive subscriptions to PDF for a specific month
     */
    public static function archiveSubscriptionsToPDF($monthYear) {
        global $conn;
        
        $query = "SELECT s.*, sen.name as sender_name 
                 FROM subscriptions s 
                 INNER JOIN senders sen ON s.sender_id = sen.id 
                 WHERE DATE_FORMAT(s.created_at, '%Y-%m') = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$monthYear]);
        $subscriptions = $stmt->fetchAll();
        
        if (empty($subscriptions)) {
            return false;
        }
        
        $filename = "logs/subscriptions_{$monthYear}.pdf";
        $filepath = __DIR__ . '/../' . $filename;
        
        // Create directory if it doesn't exist
        $dir = dirname($filepath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Generate PDF
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            // Fallback: save HTML log if TCPDF not installed
            $htmlFile = __DIR__ . '/../logs/subscriptions_' . $monthYear . '.html';
            if (!is_dir(dirname($htmlFile))) {
                mkdir(dirname($htmlFile), 0755, true);
            }
            $html = '<h2>Subscriptions Log - ' . htmlspecialchars($monthYear) . '</h2><table border="1" cellpadding="5" cellspacing="0">';
            $html .= '<tr><th>ID</th><th>Sender</th><th>Plan</th><th>Amount</th><th>Status</th><th>Date/Time</th></tr>';
            foreach ($subscriptions as $subscription) {
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars((string)$subscription['id']) . '</td>';
                $html .= '<td>' . htmlspecialchars(substr((string)$subscription['sender_name'], 0, 20)) . '</td>';
                $html .= '<td>' . htmlspecialchars((string)$subscription['plan_name']) . '</td>';
                $html .= '<td>₹' . number_format((float)$subscription['amount'], 2) . '</td>';
                $html .= '<td>' . htmlspecialchars((string)$subscription['status']) . '</td>';
                $html .= '<td>' . htmlspecialchars(date('M j, H:i', strtotime((string)$subscription['created_at']))) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
            file_put_contents($htmlFile, $html);
            
            // Log path
            $query = "INSERT INTO system_logs (log_type, log_data, month_year, file_path) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                'subscriptions',
                json_encode($subscriptions),
                $monthYear,
                'logs/subscriptions_' . $monthYear . '.html'
            ]);
            return 'logs/subscriptions_' . $monthYear . '.html';
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('System');
        $pdf->SetTitle("Subscriptions Log - {$monthYear}");
        
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, "Subscriptions Log - {$monthYear}", 0, 1, 'C');
        $pdf->Ln(10);
        
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Sender', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Plan', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Amount (₹)', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Status', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Date/Time', 1, 1, 'C');
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($subscriptions as $subscription) {
            $pdf->Cell(15, 8, $subscription['id'], 1, 0, 'C');
            $pdf->Cell(40, 8, substr($subscription['sender_name'], 0, 20), 1, 0, 'L');
            $pdf->Cell(40, 8, $subscription['plan_name'], 1, 0, 'L');
            $pdf->Cell(30, 8, '₹' . number_format($subscription['amount'], 2), 1, 0, 'R');
            $pdf->Cell(25, 8, $subscription['status'], 1, 0, 'C');
            $pdf->Cell(25, 8, date('M j, H:i', strtotime($subscription['created_at'])), 1, 1, 'C');
        }
        
        $pdf->Output($filepath, 'F');
        
        // Save to system_logs table
        $query = "INSERT INTO system_logs (log_type, log_data, month_year, file_path) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            'subscriptions',
            json_encode($subscriptions),
            $monthYear,
            $filename
        ]);
        
        return $filename;
    }
    
    /**
     * Archive system logs to PDF for a specific month
     */
    public static function archiveSystemLogsToPDF($monthYear) {
        global $conn;
        
        $query = "SELECT * FROM system_logs WHERE month_year = ? ORDER BY created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute([$monthYear]);
        $system_logs = $stmt->fetchAll();
        
        if (empty($system_logs)) {
            return false;
        }
        
        $filename = "logs/system_{$monthYear}.pdf";
        $filepath = __DIR__ . '/../' . $filename;
        
        // Create directory if it doesn't exist
        $dir = dirname($filepath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Generate PDF
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            // Fallback: save HTML log if TCPDF not installed
            $htmlFile = __DIR__ . '/../logs/system_' . $monthYear . '.html';
            if (!is_dir(dirname($htmlFile))) {
                mkdir(dirname($htmlFile), 0755, true);
            }
            $html = '<h2>System Logs - ' . htmlspecialchars($monthYear) . '</h2><table border="1" cellpadding="5" cellspacing="0">';
            $html .= '<tr><th>ID</th><th>Log Type</th><th>Month/Year</th><th>File Path</th><th>Created</th></tr>';
            foreach ($system_logs as $log) {
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars((string)$log['id']) . '</td>';
                $html .= '<td>' . htmlspecialchars((string)$log['log_type']) . '</td>';
                $html .= '<td>' . htmlspecialchars((string)$log['month_year']) . '</td>';
                $html .= '<td>' . htmlspecialchars((string)$log['file_path']) . '</td>';
                $html .= '<td>' . htmlspecialchars(date('M j, H:i', strtotime((string)$log['created_at']))) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
            file_put_contents($htmlFile, $html);
            
            return 'logs/system_' . $monthYear . '.html';
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('System');
        $pdf->SetTitle("System Logs - {$monthYear}");
        
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, "System Logs - {$monthYear}", 0, 1, 'C');
        $pdf->Ln(10);
        
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Log Type', 1, 0, 'C');
        $pdf->Cell(30, 8, 'Month/Year', 1, 0, 'C');
        $pdf->Cell(80, 8, 'File Path', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Created', 1, 1, 'C');
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($system_logs as $log) {
            $pdf->Cell(15, 8, $log['id'], 1, 0, 'C');
            $pdf->Cell(30, 8, $log['log_type'], 1, 0, 'C');
            $pdf->Cell(30, 8, $log['month_year'], 1, 0, 'C');
            $pdf->Cell(80, 8, $log['file_path'], 1, 0, 'L');
            $pdf->Cell(25, 8, date('M j, H:i', strtotime($log['created_at'])), 1, 1, 'C');
        }
        
        $pdf->Output($filepath, 'F');
        
        return $filename;
    }
    
    public static function archiveLogsToPDF($logType, $monthYear) {
        global $conn;
        
        $query = "SELECT * FROM activity_logs WHERE DATE_FORMAT(created_at, '%Y-%m') = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$monthYear]);
        $logs = $stmt->fetchAll();
        
        if (empty($logs)) {
            return false;
        }
        
        $filename = "logs/{$logType}_{$monthYear}.pdf";
        $filepath = __DIR__ . '/../' . $filename;
        
        // Create directory if it doesn't exist
        $dir = dirname($filepath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Generate PDF
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            // Fallback: save HTML log if TCPDF not installed
            $htmlFile = __DIR__ . '/../logs/activity_' . $monthYear . '.html';
            if (!is_dir(dirname($htmlFile))) {
                mkdir(dirname($htmlFile), 0755, true);
            }
            $html = '<h2>Activity Logs - ' . htmlspecialchars($monthYear) . '</h2><table border="1" cellpadding="5" cellspacing="0">';
            $html .= '<tr><th>ID</th><th>User</th><th>Action</th><th>Details</th><th>Date/Time</th></tr>';
            foreach ($logs as $log) {
                $user = $log['sender_name'] ?: ($log['admin_name'] ?: 'System');
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars((string)$log['id']) . '</td>';
                $html .= '<td>' . htmlspecialchars(substr((string)$user, 0, 20)) . '</td>';
                $html .= '<td>' . htmlspecialchars(substr((string)$log['action'], 0, 30)) . '</td>';
                $html .= '<td>' . htmlspecialchars(substr((string)$log['details'], 0, 40)) . '</td>';
                $html .= '<td>' . htmlspecialchars(date('M j, H:i', strtotime((string)$log['created_at']))) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
            file_put_contents($htmlFile, $html);
            // Log path
            $query = "INSERT INTO system_logs (log_type, log_data, month_year, file_path) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                $logType,
                json_encode($logs),
                $monthYear,
                'logs/activity_' . $monthYear . '.html'
            ]);
            return 'logs/activity_' . $monthYear . '.html';
        }
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('System');
        $pdf->SetTitle("Activity Logs - {$monthYear}");
        
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, "Activity Logs - {$monthYear}", 0, 1, 'C');
        $pdf->Ln(10);
        
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'User', 1, 0, 'C');
        $pdf->Cell(50, 8, 'Action', 1, 0, 'C');
        $pdf->Cell(60, 8, 'Details', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Date/Time', 1, 1, 'C');
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($logs as $log) {
            $user = $log['sender_name'] ?: $log['admin_name'] ?: 'System';
            $pdf->Cell(15, 8, $log['id'], 1, 0, 'C');
            $pdf->Cell(40, 8, substr($user, 0, 20), 1, 0, 'L');
            $pdf->Cell(50, 8, substr($log['action'], 0, 30), 1, 0, 'L');
            $pdf->Cell(60, 8, substr($log['details'], 0, 40) . '...', 1, 0, 'L');
            $pdf->Cell(25, 8, date('M j, H:i', strtotime($log['created_at'])), 1, 1, 'C');
        }
        
        $pdf->Output($filepath, 'F');
        
        // Save to system_logs table
        $query = "INSERT INTO system_logs (log_type, log_data, month_year, file_path) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->execute([
            $logType,
            json_encode($logs),
            $monthYear,
            $filename
        ]);
        
        return $filename;
    }

    public static function generateSchedulesPDF($schedules, $filename = null) {
        if (!$filename) {
            $filename = 'schedules_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Scheduled Messages Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Template</th><th>Sender</th><th>Schedule Time</th><th>Status</th><th>Type</th></tr>';
            foreach ($schedules as $schedule) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($schedule['id']) . '</td>';
                echo '<td>' . htmlspecialchars($schedule['template_name'] ?? 'Custom') . '</td>';
                echo '<td>' . htmlspecialchars($schedule['sender_name']) . '</td>';
                echo '<td>' . htmlspecialchars(date('Y-m-d H:i', strtotime($schedule['schedule_time']))) . '</td>';
                echo '<td>' . htmlspecialchars($schedule['status']) . '</td>';
                echo '<td>' . htmlspecialchars($schedule['message_type']) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('WhatsApp Marketing Platform');
        $pdf->SetAuthor('Admin System');
        $pdf->SetTitle('Scheduled Messages Report');
        $pdf->SetSubject('Scheduled Messages Information');
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        
        // Add a page
        $pdf->AddPage();
        
        // Header
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Scheduled Messages Report', 0, 1, 'C');
        $pdf->Ln(8);
        
        // Table header
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 8, 'ID', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Template', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Sender', 1, 0, 'C');
        $pdf->Cell(40, 8, 'Schedule Time', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Status', 1, 0, 'C');
        $pdf->Cell(25, 8, 'Type', 1, 1, 'C');
        
        // Table data
        $pdf->SetFont('helvetica', '', 9);
        foreach ($schedules as $schedule) {
            $pdf->Cell(15, 8, $schedule['id'], 1, 0, 'C');
            $pdf->Cell(40, 8, $schedule['template_name'] ?? 'Custom', 1, 0, 'L');
            $pdf->Cell(40, 8, $schedule['sender_name'], 1, 0, 'L');
            $pdf->Cell(40, 8, date('Y-m-d H:i', strtotime($schedule['schedule_time'])), 1, 0, 'C');
            $pdf->Cell(25, 8, $schedule['status'], 1, 0, 'C');
            $pdf->Cell(25, 8, $schedule['message_type'], 1, 1, 'C');
        }
        
        // Output PDF
        $pdf->Output($filename, 'D');
    }

    public static function generateSenderProfilesPDF($senders, $filename = null) {
        if (!$filename) {
            $filename = 'sender_profiles_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            echo '<h2>Sender Profiles Report</h2>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Business</th><th>Status</th><th>Plan</th><th>Contacts</th></tr>';
            foreach ($senders as $sender) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($sender['id']) . '</td>';
                echo '<td>' . htmlspecialchars($sender['name']) . '</td>';
                echo '<td>' . htmlspecialchars($sender['email']) . '</td>';
                echo '<td>' . htmlspecialchars($sender['phone']) . '</td>';
                echo '<td>' . htmlspecialchars($sender['business_name'] ?? 'N/A') . '</td>';
                echo '<td>' . htmlspecialchars($sender['status']) . '</td>';
                echo '<td>' . htmlspecialchars($sender['plan_name'] ?? 'No Plan') . '</td>';
                echo '<td>' . htmlspecialchars($sender['contact_count'] ?? 0) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            return;
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator(APP_NAME);
        $pdf->SetAuthor('System');
        $pdf->SetTitle('Sender Profiles Report');
        $pdf->SetSubject('Sender Profiles Data');
        
        $pdf->SetHeaderData('', 0, 'Sender Profiles Report', date('Y-m-d H:i:s'));
        $pdf->setHeaderFont(['helvetica', '', 12]);
        $pdf->setFooterFont(['helvetica', '', 8]);
        
        $pdf->SetDefaultMonospacedFont('courier');
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->setImageScale(1.25);
        
        $pdf->AddPage();
        
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Sender Profiles Report', 0, 1, 'C');
        $pdf->Ln(5);
        
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(15, 7, 'ID', 1);
        $pdf->Cell(40, 7, 'Name', 1);
        $pdf->Cell(50, 7, 'Email', 1);
        $pdf->Cell(30, 7, 'Phone', 1);
        $pdf->Cell(40, 7, 'Business', 1);
        $pdf->Cell(25, 7, 'Status', 1);
        $pdf->Cell(30, 7, 'Plan', 1);
        $pdf->Cell(20, 7, 'Contacts', 1);
        $pdf->Ln();
        
        $pdf->SetFont('helvetica', '', 9);
        foreach ($senders as $sender) {
            $pdf->Cell(15, 6, $sender['id'], 1);
            $pdf->Cell(40, 6, substr($sender['name'], 0, 20), 1);
            $pdf->Cell(50, 6, substr($sender['email'], 0, 25), 1);
            $pdf->Cell(30, 6, $sender['phone'], 1);
            $pdf->Cell(40, 6, substr($sender['business_name'] ?? 'N/A', 0, 20), 1);
            $pdf->Cell(25, 6, $sender['status'], 1);
            $pdf->Cell(30, 6, substr($sender['plan_name'] ?? 'No Plan', 0, 15), 1);
            $pdf->Cell(20, 6, $sender['contact_count'] ?? 0, 1);
            $pdf->Ln();
        }
        
        $pdf->Output($filename, 'D');
    }
    

    
    public static function generateComprehensiveSenderDataPDF($data, $sender_id, $filename = null) {
        if (!$filename) {
            $filename = 'sender_comprehensive_data_' . $sender_id . '_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        $pdfClass = 'TCPDF';
        if (!class_exists($pdfClass)) {
            header('Content-Type: text/html');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            
            echo '<h2>Comprehensive Sender Data Report</h2>';
            
            // Contacts Section
            echo '<h3>Contacts (' . count($data['contacts']) . ')</h3>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Name</th><th>Phone</th><th>Email</th><th>Created</th></tr>';
            foreach ($data['contacts'] as $contact) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($contact['id']) . '</td>';
                echo '<td>' . htmlspecialchars($contact['name']) . '</td>';
                echo '<td>' . htmlspecialchars($contact['phone_number']) . '</td>';
                echo '<td>' . htmlspecialchars($contact['email'] ?? '') . '</td>';
                echo '<td>' . htmlspecialchars($contact['created_at']) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            
            echo '<br><br>';
            
            // Messages Section
            echo '<h3>Messages (' . count($data['messages']) . ')</h3>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Type</th><th>Status</th><th>Sent</th><th>Failed</th><th>Created</th></tr>';
            foreach ($data['messages'] as $message) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($message['id']) . '</td>';
                echo '<td>' . htmlspecialchars($message['message_type']) . '</td>';
                echo '<td>' . htmlspecialchars($message['status']) . '</td>';
                echo '<td>' . htmlspecialchars($message['sent_count'] ?? 0) . '</td>';
                echo '<td>' . htmlspecialchars($message['failed_count'] ?? 0) . '</td>';
                echo '<td>' . htmlspecialchars($message['created_at']) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            
            echo '<br><br>';
            
            // Classes Section
            echo '<h3>Classes (' . count($data['classes']) . ')</h3>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Name</th><th>Description</th><th>Created</th></tr>';
            foreach ($data['classes'] as $class) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($class['id']) . '</td>';
                echo '<td>' . htmlspecialchars($class['class_name']) . '</td>';
                echo '<td>' . htmlspecialchars($class['description'] ?? '') . '</td>';
                echo '<td>' . htmlspecialchars($class['created_at']) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            
            echo '<br><br>';
            
            // Subscriptions Section
            echo '<h3>Subscriptions (' . count($data['subscriptions']) . ')</h3>';
            echo '<table border="1" cellpadding="5" cellspacing="0">';
            echo '<tr><th>ID</th><th>Plan</th><th>Status</th><th>Created</th></tr>';
            foreach ($data['subscriptions'] as $subscription) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($subscription['id']) . '</td>';
                echo '<td>' . htmlspecialchars($subscription['plan_name'] ?? 'N/A') . '</td>';
                echo '<td>' . htmlspecialchars($subscription['status']) . '</td>';
                echo '<td>' . htmlspecialchars($subscription['created_at']) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            
            return;
        }
        
        $pdf = new $pdfClass('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator(APP_NAME);
        $pdf->SetAuthor('System');
        $pdf->SetTitle('Comprehensive Sender Data Report');
        $pdf->SetSubject('Complete Sender Data');
        
        $pdf->SetHeaderData('', 0, 'Comprehensive Sender Data Report', date('Y-m-d H:i:s'));
        $pdf->setHeaderFont(['helvetica', '', 12]);
        $pdf->setFooterFont(['helvetica', '', 8]);
        
        $pdf->SetDefaultMonospacedFont('courier');
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->setImageScale(1.25);
        
        $pdf->AddPage();
        
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Comprehensive Sender Data Report', 0, 1, 'C');
        $pdf->Ln(5);
        
        // Contacts Section
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 8, 'Contacts (' . count($data['contacts']) . ')', 0, 1);
        $pdf->Ln(2);
        
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(20, 6, 'ID', 1);
        $pdf->Cell(50, 6, 'Name', 1);
        $pdf->Cell(40, 6, 'Phone', 1);
        $pdf->Cell(60, 6, 'Email', 1);
        $pdf->Cell(30, 6, 'Created', 1);
        $pdf->Ln();
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($data['contacts'] as $contact) {
            $pdf->Cell(20, 5, $contact['id'], 1);
            $pdf->Cell(50, 5, substr($contact['name'], 0, 25), 1);
            $pdf->Cell(40, 5, substr($contact['phone_number'], 0, 20), 1);
            $pdf->Cell(60, 5, substr($contact['email'] ?? '', 0, 30), 1);
            $pdf->Cell(30, 5, date('Y-m-d', strtotime($contact['created_at'])), 1);
            $pdf->Ln();
        }
        
        $pdf->AddPage();
        
        // Messages Section
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 8, 'Messages (' . count($data['messages']) . ')', 0, 1);
        $pdf->Ln(2);
        
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(20, 6, 'ID', 1);
        $pdf->Cell(30, 6, 'Type', 1);
        $pdf->Cell(30, 6, 'Status', 1);
        $pdf->Cell(25, 6, 'Sent', 1);
        $pdf->Cell(25, 6, 'Failed', 1);
        $pdf->Cell(40, 6, 'Created', 1);
        $pdf->Ln();
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($data['messages'] as $message) {
            $pdf->Cell(20, 5, $message['id'], 1);
            $pdf->Cell(30, 5, $message['message_type'], 1);
            $pdf->Cell(30, 5, $message['status'], 1);
            $pdf->Cell(25, 5, $message['sent_count'] ?? 0, 1);
            $pdf->Cell(25, 5, $message['failed_count'] ?? 0, 1);
            $pdf->Cell(40, 5, date('Y-m-d', strtotime($message['created_at'])), 1);
            $pdf->Ln();
        }
        
        $pdf->AddPage();
        
        // Classes Section
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 8, 'Classes (' . count($data['classes']) . ')', 0, 1);
        $pdf->Ln(2);
        
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(20, 6, 'ID', 1);
        $pdf->Cell(60, 6, 'Name', 1);
        $pdf->Cell(80, 6, 'Description', 1);
        $pdf->Cell(30, 6, 'Created', 1);
        $pdf->Ln();
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($data['classes'] as $class) {
            $pdf->Cell(20, 5, $class['id'], 1);
            $pdf->Cell(60, 5, substr($class['class_name'], 0, 30), 1);
            $pdf->Cell(80, 5, substr($class['description'] ?? '', 0, 40), 1);
            $pdf->Cell(30, 5, date('Y-m-d', strtotime($class['created_at'])), 1);
            $pdf->Ln();
        }
        
        $pdf->AddPage();
        
        // Subscriptions Section
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 8, 'Subscriptions (' . count($data['subscriptions']) . ')', 0, 1);
        $pdf->Ln(2);
        
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(20, 6, 'ID', 1);
        $pdf->Cell(60, 6, 'Plan', 1);
        $pdf->Cell(30, 6, 'Status', 1);
        $pdf->Cell(40, 6, 'Created', 1);
        $pdf->Ln();
        
        $pdf->SetFont('helvetica', '', 8);
        foreach ($data['subscriptions'] as $subscription) {
            $pdf->Cell(20, 5, $subscription['id'], 1);
            $pdf->Cell(60, 5, substr($subscription['plan_name'] ?? 'N/A', 0, 30), 1);
            $pdf->Cell(30, 5, $subscription['status'], 1);
            $pdf->Cell(40, 5, date('Y-m-d', strtotime($subscription['created_at'])), 1);
            $pdf->Ln();
        }
        
        $pdf->Output($filename, 'D');
    }
}
?>
