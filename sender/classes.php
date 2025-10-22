<?php

require_once '../config/config.php';

requireSender();



$database = new Database();

$conn = $database->getConnection();

$sender_id = $_SESSION['sender_id'];



$message = '';

$error = '';



// Handle actions

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    

    switch ($action) {

        case 'add':

            $class_name = sanitizeInput($_POST['class_name']);

            $description = sanitizeInput($_POST['description']);

            

            // Check if class name already exists for this sender

            $query = "SELECT id FROM classes WHERE sender_id = :sender_id AND class_name = :class_name";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':sender_id', $sender_id);

            $stmt->bindParam(':class_name', $class_name);

            $stmt->execute();

            

            if ($stmt->fetch()) {

                $error = 'Class name already exists';

            } else {

                $query = "INSERT INTO classes (sender_id, class_name, description) VALUES (:sender_id, :class_name, :description)";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':sender_id', $sender_id);

                $stmt->bindParam(':class_name', $class_name);

                $stmt->bindParam(':description', $description);

                

                if ($stmt->execute()) {

                    logActivity('Class Created', "New class created: {$class_name}", $sender_id);

                    $message = 'Class created successfully';

                } else {

                    $error = 'Failed to create class';

                }

            }

            break;

            

        case 'edit':

            $class_id = $_POST['class_id'];

            $class_name = sanitizeInput($_POST['class_name']);

            $description = sanitizeInput($_POST['description']);

            

            $query = "UPDATE classes SET class_name = :class_name, description = :description 

                      WHERE id = :id AND sender_id = :sender_id";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':class_name', $class_name);

            $stmt->bindParam(':description', $description);

            $stmt->bindParam(':id', $class_id);

            $stmt->bindParam(':sender_id', $sender_id);

            

            if ($stmt->execute()) {

                logActivity('Class Updated', "Class updated: {$class_name}", $sender_id);

                $message = 'Class updated successfully';

            } else {

                $error = 'Failed to update class';

            }

            break;

            

        case 'delete':

            $class_id = $_POST['class_id'];

            

            // First remove all contact associations

            $query = "DELETE FROM number_classes WHERE class_id = :class_id";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':class_id', $class_id);

            $stmt->execute();

            

            // Then delete the class

            $query = "DELETE FROM classes WHERE id = :id AND sender_id = :sender_id";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':id', $class_id);

            $stmt->bindParam(':sender_id', $sender_id);

            

            if ($stmt->execute()) {

                logActivity('Class Deleted', "Class deleted: ID {$class_id}", $sender_id);

                $message = 'Class deleted successfully';

            } else {

                $error = 'Failed to delete class';

            }

            break;

            

        case 'add_contacts':

            $class_id = $_POST['class_id'];

            $contact_ids = $_POST['contact_ids'] ?? [];

            

            $added_count = 0;

            foreach ($contact_ids as $contact_id) {

                // Check if contact already in class

                $query = "SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':number_id', $contact_id);

                $stmt->bindParam(':class_id', $class_id);

                $stmt->execute();

                

                if (!$stmt->fetch()) {

                    $query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";

                    $stmt = $conn->prepare($query);

                    $stmt->bindParam(':number_id', $contact_id);

                    $stmt->bindParam(':class_id', $class_id);

                    $stmt->execute();

                    $added_count++;

                }

            }

            

            if ($added_count > 0) {

                logActivity('Contacts Added to Class', "{$added_count} contacts added to class", $sender_id);

                $message = "{$added_count} contacts added to class";

            } else {

                $error = 'No new contacts were added (they may already be in the class)';

            }

            break;

            

        case 'remove_contact':

            $class_id = $_POST['class_id'];

            $contact_id = $_POST['contact_id'];

            

            $query = "DELETE FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':number_id', $contact_id);

            $stmt->bindParam(':class_id', $class_id);

            

            if ($stmt->execute()) {

                logActivity('Contact Removed from Class', "Contact removed from class", $sender_id);

                $message = 'Contact removed from class';

            } else {

                $error = 'Failed to remove contact from class';

            }

            break;

            

        case 'add_to_all_classes':

            $name = trim($_POST['name']);

            $phone = trim($_POST['phone']);

            $email = trim($_POST['email'] ?? '');

            

            if (empty($name) || empty($phone)) {

                $error = 'Name and phone number are required';

                break;

            }

            

            // Check if contact already exists

            $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':sender_id', $sender_id);

            $stmt->bindParam(':phone', $phone);

            $stmt->execute();

            $existing_contact = $stmt->fetch();

            

            if ($existing_contact) {

                $contact_id = $existing_contact['id'];

                $message = 'Contact already exists, adding to all classes...';

            } else {

                // Create new contact

                $query = "INSERT INTO numbers (sender_id, name, phone_number, email) VALUES (:sender_id, :name, :phone, :email)";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':sender_id', $sender_id);

                $stmt->bindParam(':name', $name);

                $stmt->bindParam(':phone', $phone);

                $stmt->bindParam(':email', $email);

                

                if ($stmt->execute()) {

                    $contact_id = $conn->lastInsertId();

                    logActivity('Contact Added', "New contact added: $name", $sender_id);

                    $message = 'New contact created and added to all classes';

                } else {

                    $error = 'Failed to create contact';

                    break;

                }

            }

            

            // Add to all classes

            $query = "SELECT id FROM classes WHERE sender_id = :sender_id";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':sender_id', $sender_id);

            $stmt->execute();

            $all_classes = $stmt->fetchAll();

            

            $added_count = 0;

            foreach ($all_classes as $class) {

                // Check if already in this class

                $check_query = "SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

                $check_stmt = $conn->prepare($check_query);

                $check_stmt->bindParam(':number_id', $contact_id);

                $check_stmt->bindParam(':class_id', $class['id']);

                $check_stmt->execute();

                

                if (!$check_stmt->fetch()) {

                    $add_query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";

                    $add_stmt = $conn->prepare($add_query);

                    $add_stmt->bindParam(':number_id', $contact_id);

                    $add_stmt->bindParam(':class_id', $class['id']);

                    $add_stmt->execute();

                    $added_count++;

                }

            }

            

            if ($added_count > 0) {

                $message = "Contact added to $added_count classes";

            } else {

                $message = "Contact already exists in all classes";

            }

            break;

            

        case 'quick_add_contact':

            $class_id = $_POST['class_id'];

            $name = trim($_POST['name']);

            $phone = trim($_POST['phone']);

            $email = trim($_POST['email'] ?? '');

            $add_to_all = isset($_POST['add_to_all']) ? true : false;

            

            if (empty($name) || empty($phone)) {

                $error = 'Name and phone number are required';

                break;

            }

            

            // Check if contact already exists

            $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone";

            $stmt = $conn->prepare($query);

            $stmt->bindParam(':sender_id', $sender_id);

            $stmt->bindParam(':phone', $phone);

            $stmt->execute();

            $existing_contact = $stmt->fetch();

            

            if ($existing_contact) {

                $contact_id = $existing_contact['id'];

                $message = 'Contact already exists, adding to class...';

            } else {

                // Create new contact

                $query = "INSERT INTO numbers (sender_id, name, phone_number, email) VALUES (:sender_id, :name, :phone, :email)";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':sender_id', $sender_id);

                $stmt->bindParam(':name', $name);

                $stmt->bindParam(':phone', $phone);

                $stmt->bindParam(':email', $email);

                

                if ($stmt->execute()) {

                    $contact_id = $conn->lastInsertId();

                    logActivity('Contact Added', "New contact added: $name", $sender_id);

                    $message = 'New contact created and added to class';

                } else {

                    $error = 'Failed to create contact';

                    break;

                }

            }

            

            if ($add_to_all) {

                // Add to all classes

                $query = "SELECT id FROM classes WHERE sender_id = :sender_id";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':sender_id', $sender_id);

                $stmt->execute();

                $all_classes = $stmt->fetchAll();

                

                $added_count = 0;

                foreach ($all_classes as $class) {

                    // Check if already in this class

                    $check_query = "SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

                    $check_stmt = $conn->prepare($check_query);

                    $check_stmt->bindParam(':number_id', $contact_id);

                    $check_stmt->bindParam(':class_id', $class['id']);

                    $check_stmt->execute();

                    

                    if (!$check_stmt->fetch()) {

                        $add_query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";

                        $add_stmt = $conn->prepare($add_query);

                        $add_stmt->bindParam(':number_id', $contact_id);

                        $add_stmt->bindParam(':class_id', $class['id']);

                        $add_stmt->execute();

                        $added_count++;

                    }

                }

                

                if ($added_count > 0) {

                    $message = "Contact added to $added_count classes";

                } else {

                    $message = "Contact already exists in all classes";

                }

            } else {

                // Add to specific class

                $query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':number_id', $contact_id);

                $stmt->bindParam(':class_id', $class_id);

                

                if ($stmt->execute()) {

                    logActivity('Contact Added to Class', "Contact added to class", $sender_id);

                    $message = 'Contact added to class successfully';

                } else {

                    $error = 'Failed to add contact to class';

                }

            }

            break;



        case 'move_contacts':

            $from_class_id = $_POST['from_class_id'];

            $to_class_id = $_POST['to_class_id'];

            $contact_ids = $_POST['contact_ids'] ?? [];



            if ($from_class_id && $to_class_id && !empty($contact_ids)) {

                $moved_count = 0;

                foreach ($contact_ids as $contact_id) {

                    // Remove from source class

                    $del = $conn->prepare("DELETE FROM number_classes WHERE number_id = :number_id AND class_id = :class_id");

                    $del->execute([':number_id' => $contact_id, ':class_id' => $from_class_id]);



                    // Add to destination if not already exists

                    $check = $conn->prepare("SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id");

                    $check->execute([':number_id' => $contact_id, ':class_id' => $to_class_id]);

                    if (!$check->fetch()) {

                        $ins = $conn->prepare("INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)");

                        $ins->execute([':number_id' => $contact_id, ':class_id' => $to_class_id]);

                    }

                    $moved_count++;

                }

                logActivity('Contacts Moved Between Classes', "Moved {$moved_count} contacts from class {$from_class_id} to {$to_class_id}", $sender_id);

                $message = "Moved {$moved_count} contacts successfully";

            } else {

                $error = 'Please select source, destination classes and contacts';

            }

            break;



        case 'copy_contacts':

            $from_class_id = $_POST['from_class_id'];

            $to_class_id = $_POST['to_class_id'];

            $contact_ids = $_POST['contact_ids'] ?? [];



            if ($from_class_id && $to_class_id && !empty($contact_ids)) {

                $copied_count = 0;

                foreach ($contact_ids as $contact_id) {

                    // Add to destination if not already exists

                    $check = $conn->prepare("SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id");

                    $check->execute([':number_id' => $contact_id, ':class_id' => $to_class_id]);

                    if (!$check->fetch()) {

                        $ins = $conn->prepare("INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)");

                        $ins->execute([':number_id' => $contact_id, ':class_id' => $to_class_id]);

                        $copied_count++;

                    }

                }

                logActivity('Contacts Copied Between Classes', "Copied {$copied_count} contacts from class {$from_class_id} to {$to_class_id}", $sender_id);

                $message = "Copied {$copied_count} contacts successfully";

            } else {

                $error = 'Please select source, destination classes and contacts';

            }

            break;



        case 'remove_contacts_bulk':

            $class_id = $_POST['class_id'];

            $contact_ids = $_POST['contact_ids'] ?? [];



            if ($class_id && !empty($contact_ids)) {

                $removed_count = 0;

                foreach ($contact_ids as $contact_id) {

                    $query = "DELETE FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

                    $stmt = $conn->prepare($query);

                    $stmt->bindParam(':number_id', $contact_id);

                    $stmt->bindParam(':class_id', $class_id);

                    

                    if ($stmt->execute()) {

                        $removed_count++;

                    }

                }

                

                if ($removed_count > 0) {

                    logActivity('Contacts Removed from Class', "Removed {$removed_count} contacts from class", $sender_id);

                    $message = "Removed {$removed_count} contacts from class successfully";

                } else {

                    $error = 'No contacts were removed';

                }

            } else {

                $error = 'Please select contacts to remove';

            }

            break;



        case 'bulk_import':

            $import_type = $_POST['import_type'];

            $class_option = $_POST['class_option'] ?? 'existing';

            $class_id = $_POST['class_id'] ?? '';

            $new_class_name = sanitizeInput($_POST['new_class_name'] ?? '');

            

            if ($class_option === 'new') {

                if (empty($new_class_name)) {

                    $error = 'Please enter a name for the new class';

                    break;

                }

                $create_new_class = true;

            } else {

                if (empty($class_id)) {

                    $error = 'Please select a class';

                    break;

                }

                $create_new_class = false;

            }

            

            // Create new class if requested

            if ($create_new_class && !empty($new_class_name)) {

                $query = "INSERT INTO classes (sender_id, class_name, description) VALUES (:sender_id, :class_name, :description)";

                $stmt = $conn->prepare($query);

                $stmt->bindParam(':sender_id', $sender_id);

                $stmt->bindParam(':class_name', $new_class_name);

                $stmt->bindParam(':description', 'Imported contacts class');

                

                if ($stmt->execute()) {

                    $class_id = $conn->lastInsertId();

                    logActivity('Class Created', "New class created for bulk import: {$new_class_name}", $sender_id);

                } else {

                    $error = 'Failed to create new class';

                    break;

                }

            }

            

            $imported_count = 0;

            $skipped_count = 0;

            

            if ($import_type === 'csv') {

                // Handle CSV import

                if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {

                    $file = $_FILES['csv_file'];

                    $handle = fopen($file['tmp_name'], 'r');

                    

                    if ($handle) {

                        // Skip header row

                        $header = fgetcsv($handle);

                        

                        while (($data = fgetcsv($handle)) !== false) {

                            if (count($data) >= 2) {

                                $name = trim($data[0]);

                                $phone = trim($data[1]);

                                $email = trim($data[2] ?? '');

                                

                                if (!empty($name) && !empty($phone)) {

                                    // Check if contact already exists

                                    $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone";

                                    $stmt = $conn->prepare($query);

                                    $stmt->bindParam(':sender_id', $sender_id);

                                    $stmt->bindParam(':phone', $phone);

                                    $stmt->execute();

                                    $existing_contact = $stmt->fetch();

                                    

                                    if ($existing_contact) {

                                        $contact_id = $existing_contact['id'];

                                    } else {

                                        // Create new contact

                                        $query = "INSERT INTO numbers (sender_id, name, phone_number, email) VALUES (:sender_id, :name, :phone, :email)";

                                        $stmt = $conn->prepare($query);

                                        $stmt->bindParam(':sender_id', $sender_id);

                                        $stmt->bindParam(':name', $name);

                                        $stmt->bindParam(':phone', $phone);

                                        $stmt->bindParam(':email', $email);

                                        

                                        if ($stmt->execute()) {

                                            $contact_id = $conn->lastInsertId();

                                        } else {

                                            $skipped_count++;

                                            continue;

                                        }

                                    }

                                    

                                    // Add to class if not already exists

                                    $check_query = "SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

                                    $check_stmt = $conn->prepare($check_query);

                                    $check_stmt->bindParam(':number_id', $contact_id);

                                    $check_stmt->bindParam(':class_id', $class_id);

                                    $check_stmt->execute();

                                    

                                    if (!$check_stmt->fetch()) {

                                        $add_query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";

                                        $add_stmt = $conn->prepare($add_query);

                                        $add_stmt->bindParam(':number_id', $contact_id);

                                        $add_stmt->bindParam(':class_id', $class_id);

                                        $add_stmt->execute();

                                        $imported_count++;

                                    } else {

                                        $skipped_count++;

                                    }

                                } else {

                                    $skipped_count++;

                                }

                            }

                        }

                        fclose($handle);

                    }

                }

            } elseif ($import_type === 'vcf') {

                // Handle VCF import

                if (isset($_FILES['vcf_file']) && $_FILES['vcf_file']['error'] === UPLOAD_ERR_OK) {

                    $file = $_FILES['vcf_file'];

                    $content = file_get_contents($file['tmp_name']);

                    

                    // Parse VCF content

                    $vcf_entries = explode('BEGIN:VCARD', $content);

                    

                    foreach ($vcf_entries as $entry) {

                        if (empty(trim($entry))) continue;

                        

                        $entry = 'BEGIN:VCARD' . $entry;

                        

                        // Extract name

                        preg_match('/FN:(.*?)(?:\r?\n|$)/', $entry, $name_match);

                        $name = trim($name_match[1] ?? '');

                        

                        // Extract phone

                        preg_match('/TEL[^:]*:(.*?)(?:\r?\n|$)/', $entry, $phone_match);

                        $phone = trim($phone_match[1] ?? '');

                        

                        // Extract email

                        preg_match('/EMAIL[^:]*:(.*?)(?:\r?\n|$)/', $entry, $email_match);

                        $email = trim($email_match[1] ?? '');

                        

                        if (!empty($name) && !empty($phone)) {

                            // Check if contact already exists

                            $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone";

                            $stmt = $conn->prepare($query);

                            $stmt->bindParam(':sender_id', $sender_id);

                            $stmt->bindParam(':phone', $phone);

                            $stmt->execute();

                            $existing_contact = $stmt->fetch();

                            

                            if ($existing_contact) {

                                $contact_id = $existing_contact['id'];

                            } else {

                                // Create new contact

                                $query = "INSERT INTO numbers (sender_id, name, phone_number, email) VALUES (:sender_id, :name, :phone, :email)";

                                $stmt = $conn->prepare($query);

                                $stmt->bindParam(':sender_id', $sender_id);

                                $stmt->bindParam(':name', $name);

                                $stmt->bindParam(':phone', $phone);

                                $stmt->bindParam(':email', $email);

                                

                                if ($stmt->execute()) {

                                    $contact_id = $conn->lastInsertId();

                                } else {

                                    $skipped_count++;

                                    continue;

                                }

                            }

                            

                            // Add to class if not already exists

                            $check_query = "SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";

                            $check_stmt = $conn->prepare($check_query);

                            $check_stmt->bindParam(':number_id', $contact_id);

                            $check_stmt->bindParam(':class_id', $class_id);

                            $check_stmt->execute();

                            

                            if (!$check_stmt->fetch()) {

                                $add_query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";

                                $add_stmt = $conn->prepare($add_query);

                                $add_stmt->bindParam(':number_id', $contact_id);

                                $add_stmt->bindParam(':class_id', $class_id);

                                $add_stmt->execute();

                                $imported_count++;

                            } else {

                                $skipped_count++;

                            }

                        } else {

                            $skipped_count++;

                        }

                    }

                }

            }

            

            if ($imported_count > 0) {

                logActivity('Bulk Import Contacts', "Imported {$imported_count} contacts to class ID {$class_id}", $sender_id);

                $message = "Successfully imported {$imported_count} contacts to class. Skipped: {$skipped_count}";

            } else {

                $error = 'No contacts were imported. Please check your file format.';

            }

            break;

    }

}



// Handle exports per class

if (($_GET['action'] ?? '') && isset($_GET['export_class_id'])) {

    $export_action = $_GET['action'];

    $export_class_id = (int)$_GET['export_class_id'];



    $q = $conn->prepare("SELECT n.* FROM numbers n INNER JOIN number_classes nc ON n.id = nc.number_id WHERE nc.class_id = :class_id AND n.sender_id = :sender_id ORDER BY n.name");

    $q->execute([':class_id' => $export_class_id, ':sender_id' => $sender_id]);

    $class_contacts = $q->fetchAll();



    require_once '../includes/pdf_generator.php';

    if ($export_action === 'export_excel') {

        PDFGenerator::generateContactsExcel($class_contacts, 'class_contacts_' . $export_class_id . '_' . date('Y-m-d_H-i-s') . '.xlsx');

        exit;

    }

    if ($export_action === 'export_vcf') {

        PDFGenerator::generateVCF($class_contacts, 'class_contacts_' . $export_class_id . '_' . date('Y-m-d_H-i-s') . '.vcf');

        exit;

    }

    if ($export_action === 'export_pdf') {

        PDFGenerator::generateContactsPDF($class_contacts, 'Class Contacts', 'class_contacts_' . $export_class_id . '_' . date('Y-m-d_H-i-s') . '.pdf');

        exit;

    }

}



// Get classes with contact counts

$query = "SELECT c.*, COUNT(nc.number_id) as contact_count 

          FROM classes c 

          LEFT JOIN number_classes nc ON c.id = nc.class_id 

          WHERE c.sender_id = :sender_id 

          GROUP BY c.id 

          ORDER BY c.created_at DESC";

$stmt = $conn->prepare($query);

$stmt->bindParam(':sender_id', $sender_id);

$stmt->execute();

$classes = $stmt->fetchAll();



// Get all contacts for adding to classes

$query = "SELECT * FROM numbers WHERE sender_id = :sender_id ORDER BY name";

$stmt = $conn->prepare($query);

$stmt->bindParam(':sender_id', $sender_id);

$stmt->execute();

$all_contacts = $stmt->fetchAll();

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Classes - <?php echo APP_NAME; ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    <style>

        .sidebar {

            min-height: 100vh;

            background: linear-gradient(135deg, #25D366 0%, #128C7E 100%);

        }

        .sidebar .nav-link {

            color: rgba(255, 255, 255, 0.8);

            padding: 0.75rem 1rem;

            border-radius: 0.5rem;

            margin: 0.25rem 0;

        }

        .sidebar .nav-link:hover,

        .sidebar .nav-link.active {

            color: white;

            background: rgba(255, 255, 255, 0.1);

        }

        .main-content {

            background-color: #f8f9fa;

            min-height: 100vh;

        }

    </style>

</head>

<body>

    <div class="container-fluid">

        <div class="row">

            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <?php include __DIR__ . '/includes/sender_sidebar.php'; ?>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">

                <div class="main-content">

                    <!-- Header -->

                    <div class="bg-white shadow-sm p-3 mb-4">

                        <div class="d-flex justify-content-between align-items-center">

                            <h4 class="mb-0">Classes</h4>

                            <div class="d-flex align-items-center">

                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>

                                <div class="dropdown">

                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">

                                        <i class="fas fa-user-circle me-1"></i>

                                        <?php echo $_SESSION['user_name']; ?>

                                    </button>

                                    <ul class="dropdown-menu">

                                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>

                                        <li><a class="dropdown-item" href="subscription.php"><i class="fas fa-credit-card me-2"></i>Subscription</a></li>

                                        <li><hr class="dropdown-divider"></li>

                                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>

                                    </ul>

                                </div>

                            </div>

                        </div>

                    </div>

                    

                    <!-- Messages -->

                    <?php if ($message): ?>

                        <div class="alert alert-success alert-dismissible fade show" role="alert">

                            <i class="fas fa-check-circle me-2"></i>

                            <?php echo $message; ?>

                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

                        </div>

                    <?php endif; ?>

                    

                    <?php if ($error): ?>

                        <div class="alert alert-danger alert-dismissible fade show" role="alert">

                            <i class="fas fa-exclamation-triangle me-2"></i>

                            <?php echo $error; ?>

                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

                        </div>

                    <?php endif; ?>

                    

                    <!-- Add Class Button -->

                    <div class="bg-white p-3 mb-4 rounded shadow-sm">

                        <div class="d-flex justify-content-between align-items-center">

                            <h6 class="mb-0">Manage Classes</h6>

                            <div>

                                <button type="button" class="btn btn-info me-2" data-bs-toggle="modal" data-bs-target="#bulkImportModal">

                                    <i class="fas fa-upload me-1"></i>

                                    Bulk Import Contacts

                                </button>

                                <button type="button" class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#addToAllModal">

                                    <i class="fas fa-user-plus me-1"></i>

                                    Add Contact to All Classes

                                </button>

                                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addClassModal">

                                    <i class="fas fa-plus me-1"></i>

                                    Create Class

                                </button>

                            </div>

                        </div>

                    </div>

                    

                    <!-- Classes Grid -->

                    <?php if (empty($classes)): ?>

                        <div class="bg-white rounded shadow-sm p-4 text-center">

                            <i class="fas fa-layer-group fa-3x text-muted mb-3"></i>

                            <h5 class="text-muted">No classes created yet</h5>

                            <p class="text-muted">Create your first class to organize your contacts.</p>

                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addClassModal">

                                <i class="fas fa-plus me-1"></i>

                                Create Class

                            </button>

                        </div>

                    <?php else: ?>

                        <div class="row">

                            <?php foreach ($classes as $class): ?>

                                <div class="col-md-6 col-lg-4 mb-4">

                                    <div class="card h-100">

                                        <div class="card-body">

                                            <div class="d-flex justify-content-between align-items-start mb-3">

                                                <h5 class="card-title mb-0"><?php echo htmlspecialchars($class['class_name']); ?></h5>

                                                <div class="dropdown">

                                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">

                                                        <i class="fas fa-ellipsis-v"></i>

                                                    </button>

                                                    <ul class="dropdown-menu">

                                                        <li class="dropdown-header">Exports</li>

                                                        <li>

                                                            <a class="dropdown-item" href="?action=export_excel&export_class_id=<?php echo $class['id']; ?>">

                                                                <i class="fas fa-file-excel me-2"></i>Export Excel

                                                            </a>

                                                        </li>

                                                        <li>

                                                            <a class="dropdown-item" href="?action=export_pdf&export_class_id=<?php echo $class['id']; ?>">

                                                                <i class="fas fa-file-pdf me-2"></i>Export PDF

                                                            </a>

                                                        </li>

                                                        <li>

                                                            <a class="dropdown-item" href="?action=export_vcf&export_class_id=<?php echo $class['id']; ?>">

                                                                <i class="fas fa-address-card me-2"></i>Export VCF

                                                            </a>

                                                        </li>

                                                        <li><hr class="dropdown-divider"></li>

                                                        <li>

                                                            <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#editClassModal<?php echo $class['id']; ?>">

                                                                <i class="fas fa-edit me-2"></i>Edit

                                                            </a>

                                                        </li>

                                                        <li>

                                                            <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#manageContactsModal<?php echo $class['id']; ?>">

                                                                <i class="fas fa-users me-2"></i>Manage Contacts

                                                            </a>

                                                        </li>

                                                        <li><hr class="dropdown-divider"></li>

                                                        <li>

                                                            <a class="dropdown-item text-danger" href="#" onclick="deleteClass(<?php echo $class['id']; ?>, '<?php echo htmlspecialchars($class['class_name']); ?>')">

                                                                <i class="fas fa-trash me-2"></i>Delete

                                                            </a>

                                                        </li>

                                                    </ul>

                                                </div>

                                            </div>

                                            

                                            <p class="card-text text-muted">

                                                <?php echo htmlspecialchars($class['description']); ?>

                                            </p>

                                            

                                            <div class="d-flex justify-content-between align-items-center">

                                                <span class="badge bg-primary">

                                                    <i class="fas fa-users me-1"></i>

                                                    <?php echo $class['contact_count']; ?> contacts

                                                </span>

                                                <small class="text-muted">

                                                    Created <?php echo date('M j, Y', strtotime($class['created_at'])); ?>

                                                </small>

                                            </div>

                                        </div>

                                    </div>

                                </div>

                                

                                <!-- Edit Class Modal -->

                                <div class="modal fade" id="editClassModal<?php echo $class['id']; ?>" tabindex="-1">

                                    <div class="modal-dialog">

                                        <div class="modal-content">

                                            <div class="modal-header">

                                                <h5 class="modal-title">Edit Class</h5>

                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                                            </div>

                                            <form method="POST">

                                                <div class="modal-body">

                                                    <input type="hidden" name="action" value="edit">

                                                    <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">

                                                    

                                                    <div class="mb-3">

                                                        <label class="form-label">Class Name <span class="text-danger">*</span></label>

                                                        <input type="text" class="form-control" name="class_name" 

                                                               value="<?php echo htmlspecialchars($class['class_name']); ?>" required>

                                                    </div>

                                                    

                                                    <div class="mb-3">

                                                        <label class="form-label">Description</label>

                                                        <textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($class['description']); ?></textarea>

                                                    </div>

                                                </div>

                                                <div class="modal-footer">

                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                                                    <button type="submit" class="btn btn-primary">Update Class</button>

                                                </div>

                                            </form>

                                        </div>

                                    </div>

                                </div>

                                

                                <!-- Manage Contacts Modal -->

                                <div class="modal fade" id="manageContactsModal<?php echo $class['id']; ?>" tabindex="-1">

                                    <div class="modal-dialog modal-lg">

                                        <div class="modal-content">

                                            <div class="modal-header">

                                                <h5 class="modal-title">Manage Contacts: <?php echo htmlspecialchars($class['class_name']); ?></h5>

                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                                            </div>

                                            <div class="modal-body">

                                                <!-- Quick Add New Contact -->

                                                <div class="mb-4 p-3 bg-light rounded">

                                                    <h6 class="text-primary">

                                                        <i class="fas fa-user-plus me-2"></i>

                                                        Quick Add New Contact

                                                    </h6>

                                                    <form method="POST" id="quickAddForm<?php echo $class['id']; ?>">

                                                        <input type="hidden" name="action" value="quick_add_contact">

                                                        <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">

                                                        

                                                        <div class="row">

                                                            <div class="col-md-6">

                                                                <div class="mb-3">

                                                                    <label class="form-label">Name <span class="text-danger">*</span></label>

                                                                    <input type="text" class="form-control" name="name" required>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <div class="mb-3">

                                                                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>

                                                                    <input type="tel" class="form-control" name="phone" required>

                                                                </div>

                                                            </div>

                                                        </div>

                                                        

                                                        <div class="mb-3">

                                                            <label class="form-label">Email (Optional)</label>

                                                            <input type="email" class="form-control" name="email">

                                                        </div>

                                                        

                                                        <div class="mb-3">

                                                            <div class="form-check">

                                                                <input class="form-check-input" type="checkbox" name="add_to_all" id="addToAll<?php echo $class['id']; ?>">

                                                                <label class="form-check-label" for="addToAll<?php echo $class['id']; ?>">

                                                                    <strong>Add to ALL classes</strong>

                                                                    <small class="text-muted d-block">This will add the contact to every class you have</small>

                                                                </label>

                                                            </div>

                                                        </div>

                                                        

                                                        <button type="submit" class="btn btn-success btn-sm">

                                                            <i class="fas fa-plus me-1"></i>

                                                            Add New Contact

                                                        </button>

                                                    </form>

                                                </div>

                                                

                                                <hr>

                                                

                                                <!-- Add Existing Contacts Form -->

                                                <div class="mb-4">

                                                    <h6>Add Existing Contacts to Class</h6>

                                                    <form method="POST" id="addContactsForm<?php echo $class['id']; ?>">

                                                        <input type="hidden" name="action" value="add_contacts">

                                                        <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">

                                                        

                                                        <div class="mb-3">

                                                            <label class="form-label">Select Contacts</label>

                                                            <select class="form-select" name="contact_ids[]" multiple size="5">

                                                                <?php foreach ($all_contacts as $contact): ?>

                                                                    <option value="<?php echo $contact['id']; ?>">

                                                                        <?php echo htmlspecialchars($contact['name'] . ' (' . $contact['phone_number'] . ')'); ?>

                                                                    </option>

                                                                <?php endforeach; ?>

                                                            </select>

                                                            <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple contacts</small>

                                                        </div>

                                                        

                                                        <button type="submit" class="btn btn-primary btn-sm">

                                                            <i class="fas fa-plus me-1"></i>

                                                            Add Selected Contacts

                                                        </button>

                                                    </form>

                                                </div>

                                                

                                                <hr>

                                                

                                                <!-- Current Contacts -->

                                                <div>

                                                    <h6>Current Contacts in Class</h6>

                                                    <?php

                                                    // Get contacts in this class

                                                    $query = "SELECT n.* FROM numbers n 

                                                             INNER JOIN number_classes nc ON n.id = nc.number_id 

                                                             WHERE nc.class_id = :class_id 

                                                             ORDER BY n.name";

                                                    $stmt = $conn->prepare($query);

                                                    $stmt->bindParam(':class_id', $class['id']);

                                                    $stmt->execute();

                                                    $class_contacts = $stmt->fetchAll();

                                                    ?>

                                                    

                                                    <?php if (empty($class_contacts)): ?>

                                                        <p class="text-muted">No contacts in this class yet.</p>

                                                    <?php else: ?>

                                                        <!-- Bulk Operations -->

                                                        <div class="mb-3 p-3 bg-light rounded">

                                                            <div class="d-flex justify-content-between align-items-center mb-2">

                                                                <h6 class="mb-0">

                                                                    <i class="fas fa-tasks me-2"></i>

                                                                    Bulk Operations

                                                                </h6>

                                                                <div class="form-check">

                                                                    <input class="form-check-input" type="checkbox" id="selectAll<?php echo $class['id']; ?>" onchange="toggleAllContacts(<?php echo $class['id']; ?>)">

                                                                    <label class="form-check-label" for="selectAll<?php echo $class['id']; ?>">

                                                                        <strong>Select All</strong>

                                                                    </label>

                                                                </div>

                                                            </div>

                                                            

                                                            <div class="row">

                                                                <div class="col-md-4">

                                                                    <form method="POST" id="bulkMoveForm<?php echo $class['id']; ?>">

                                                                        <input type="hidden" name="action" value="move_contacts">

                                                                        <input type="hidden" name="from_class_id" value="<?php echo $class['id']; ?>">

                                                                        <div class="input-group input-group-sm">

                                                                            <select name="to_class_id" class="form-select form-select-sm" required>

                                                                                <option value="">Select class</option>

                                                                                <?php foreach ($classes as $c2): if ($c2['id'] == $class['id']) continue; ?>

                                                                                    <option value="<?php echo $c2['id']; ?>"><?php echo htmlspecialchars($c2['class_name']); ?></option>

                                                                                <?php endforeach; ?>

                                                                            </select>

                                                                            <button type="submit" class="btn btn-sm btn-primary" onclick="return submitBulkForm('move', <?php echo $class['id']; ?>)">

                                                                                <i class="fas fa-arrow-right me-1"></i>Move

                                                                            </button>

                                                                        </div>

                                                                    </form>

                                                                </div>

                                                                <div class="col-md-4">

                                                                    <form method="POST" id="bulkCopyForm<?php echo $class['id']; ?>">

                                                                        <input type="hidden" name="action" value="copy_contacts">

                                                                        <input type="hidden" name="from_class_id" value="<?php echo $class['id']; ?>">

                                                                        <div class="input-group input-group-sm">

                                                                            <select name="to_class_id" class="form-select form-select-sm" required>

                                                                                <option value="">Select class</option>

                                                                                <?php foreach ($classes as $c2): if ($c2['id'] == $class['id']) continue; ?>

                                                                                    <option value="<?php echo $c2['id']; ?>"><?php echo htmlspecialchars($c2['class_name']); ?></option>

                                                                                <?php endforeach; ?>

                                                                            </select>

                                                                            <button type="submit" class="btn btn-sm btn-secondary" onclick="return submitBulkForm('copy', <?php echo $class['id']; ?>)">

                                                                                <i class="fas fa-copy me-1"></i>Copy

                                                                            </button>

                                                                        </div>

                                                                    </form>

                                                                </div>

                                                                <div class="col-md-4">

                                                                    <form method="POST" id="bulkRemoveForm<?php echo $class['id']; ?>">

                                                                        <input type="hidden" name="action" value="remove_contacts_bulk">

                                                                        <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">

                                                                        <button type="submit" class="btn btn-sm btn-danger w-100" onclick="return submitBulkForm('remove', <?php echo $class['id']; ?>)">

                                                                            <i class="fas fa-trash me-1"></i>Remove

                                                                        </button>

                                                                    </form>

                                                                </div>

                                                            </div>

                                                        </div>

                                                        

                                                        <!-- Contacts List with Checkboxes -->

                                                        <div class="list-group">

                                                            <?php foreach ($class_contacts as $contact): ?>

                                                                <div class="list-group-item d-flex justify-content-between align-items-center">

                                                                    <div class="d-flex align-items-center">

                                                                        <div class="form-check me-3">

                                                                            <input class="form-check-input contact-checkbox" type="checkbox" 

                                                                                   value="<?php echo $contact['id']; ?>" 

                                                                                   id="contact<?php echo $contact['id']; ?>"

                                                                                   name="contact_ids[]">

                                                                        </div>

                                                                    <div>

                                                                        <strong><?php echo htmlspecialchars($contact['name']); ?></strong>

                                                                        <br>

                                                                        <small class="text-muted"><?php echo htmlspecialchars($contact['phone_number']); ?></small>

                                                                    </div>

                                                                    </div>

                                                                    <div class="btn-group btn-group-sm">

                                                                    <form method="POST" style="display: inline;">

                                                                        <input type="hidden" name="action" value="remove_contact">

                                                                        <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">

                                                                        <input type="hidden" name="contact_id" value="<?php echo $contact['id']; ?>">

                                                                            <button type="submit" class="btn btn-outline-danger" 

                                                                                onclick="return confirm('Remove this contact from the class?')">

                                                                            <i class="fas fa-times"></i>

                                                                        </button>

                                                                        </form>

                                                                        <div class="dropup">

                                                                            <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">

                                                                                <i class="fas fa-exchange-alt"></i>

                                                                            </button>

                                                                            <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 260px;">

                                                                                <form method="POST" class="mb-2">

                                                                                    <input type="hidden" name="action" value="move_contacts">

                                                                                    <input type="hidden" name="from_class_id" value="<?php echo $class['id']; ?>">

                                                                                    <input type="hidden" name="contact_ids[]" value="<?php echo $contact['id']; ?>">

                                                                                    <label class="form-label">Move to class</label>

                                                                                    <select name="to_class_id" class="form-select form-select-sm mb-2">

                                                                                        <?php foreach ($classes as $c2): if ($c2['id'] == $class['id']) continue; ?>

                                                                                            <option value="<?php echo $c2['id']; ?>"><?php echo htmlspecialchars($c2['class_name']); ?></option>

                                                                                        <?php endforeach; ?>

                                                                                    </select>

                                                                                    <button type="submit" class="btn btn-sm btn-primary w-100">Move</button>

                                                                                </form>

                                                                                <form method="POST">

                                                                                    <input type="hidden" name="action" value="copy_contacts">

                                                                                    <input type="hidden" name="from_class_id" value="<?php echo $class['id']; ?>">

                                                                                    <input type="hidden" name="contact_ids[]" value="<?php echo $contact['id']; ?>">

                                                                                    <label class="form-label">Copy to class</label>

                                                                                    <select name="to_class_id" class="form-select form-select-sm mb-2">

                                                                                        <?php foreach ($classes as $c2): if ($c2['id'] == $class['id']) continue; ?>

                                                                                            <option value="<?php echo $c2['id']; ?>"><?php echo htmlspecialchars($c2['class_name']); ?></option>

                                                                                        <?php endforeach; ?>

                                                                                    </select>

                                                                                    <button type="submit" class="btn btn-sm btn-secondary w-100">Copy</button>

                                                                    </form>

                                                                            </div>

                                                                        </div>

                                                                    </div>

                                                                </div>

                                                            <?php endforeach; ?>

                                                        </div>

                                                    <?php endif; ?>

                                                </div>

                                            </div>

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

    

    <!-- Add Class Modal -->

    <div class="modal fade" id="addClassModal" tabindex="-1">

        <div class="modal-dialog">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">Create New Class</h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="add">

                        

                        <div class="mb-3">

                            <label class="form-label">Class Name <span class="text-danger">*</span></label>

                            <input type="text" class="form-control" name="class_name" required>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Description</label>

                            <textarea class="form-control" name="description" rows="3" placeholder="Describe this class..."></textarea>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">Create Class</button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <!-- Bulk Import Modal -->

    <div class="modal fade" id="bulkImportModal" tabindex="-1">

        <div class="modal-dialog modal-lg">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">

                        <i class="fas fa-upload me-2"></i>

                        Bulk Import Contacts to Class

                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST" enctype="multipart/form-data">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="bulk_import">

                        

                        <div class="alert alert-info">

                            <i class="fas fa-info-circle me-2"></i>

                            Import contacts from CSV or VCF files directly into a class. You can also create a new class during import.

                        </div>

                        

                        <!-- Import Type Selection -->

                        <div class="mb-3">

                            <label class="form-label">Import Type <span class="text-danger">*</span></label>

                            <select class="form-select" name="import_type" id="importType" onchange="toggleImportFields()">

                                <option value="">Select import type</option>

                                <option value="csv">CSV File</option>

                                <option value="vcf">VCF File</option>

                            </select>

                        </div>

                        

                        <!-- CSV Import Fields -->

                        <div id="csvFields" style="display: none;">

                            <div class="mb-3">

                                <label class="form-label">CSV File <span class="text-danger">*</span></label>

                                <input type="file" class="form-control" name="csv_file" accept=".csv">

                                <small class="form-text text-muted">

                                    CSV format: Name, Phone, Email (optional). First row should be headers.

                                </small>

                            </div>

                        </div>

                        

                        <!-- VCF Import Fields -->

                        <div id="vcfFields" style="display: none;">

                            <div class="mb-3">

                                <label class="form-label">VCF File <span class="text-danger">*</span></label>

                                <input type="file" class="form-control" name="vcf_file" accept=".vcf">

                                <small class="form-text text-muted">

                                    VCF (vCard) format containing contact information.

                                </small>

                            </div>

                        </div>

                        

                        <!-- Class Selection -->

                        <div class="mb-3">

                            <label class="form-label">Target Class</label>

                            <div class="form-check">

                                <input class="form-check-input" type="radio" name="class_option" value="existing" id="existingClass" checked onchange="toggleClassOptions()">

                                <label class="form-check-label" for="existingClass">

                                    Use Existing Class

                                </label>

                            </div>

                            <div class="form-check">

                                <input class="form-check-input" type="radio" name="class_option" value="new" id="newClass" onchange="toggleClassOptions()">

                                <label class="form-check-label" for="newClass">

                                    Create New Class

                                </label>

                            </div>

                        </div>

                        

                        <!-- Existing Class Selection -->

                        <div id="existingClassSelection" class="mb-3">

                            <label class="form-label">Select Class <span class="text-danger">*</span></label>

                            <select class="form-select" name="class_id">

                                <option value="">Select a class</option>

                                <?php foreach ($classes as $class): ?>

                                    <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        

                        <!-- New Class Creation -->

                        <div id="newClassCreation" class="mb-3" style="display: none;">

                            <label class="form-label">New Class Name <span class="text-danger">*</span></label>

                            <input type="text" class="form-control" name="new_class_name" placeholder="Enter new class name">

                        </div>

                        

                        <div class="alert alert-warning">

                            <i class="fas fa-exclamation-triangle me-2"></i>

                            <strong>Note:</strong> 

                            <ul class="mb-0 mt-2">

                                <li>Contacts with existing phone numbers will be updated, not duplicated</li>

                                <li>Contacts already in the target class will be skipped</li>

                                <li>Maximum file size: 5MB</li>

                            </ul>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">

                            <i class="fas fa-upload me-1"></i>

                            Import Contacts

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <!-- Add to All Classes Modal -->

    <div class="modal fade" id="addToAllModal" tabindex="-1">

        <div class="modal-dialog">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">

                        <i class="fas fa-user-plus me-2"></i>

                        Add Contact to All Classes

                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="add_to_all_classes">

                        

                        <div class="alert alert-info">

                            <i class="fas fa-info-circle me-2"></i>

                            This will create a new contact and add it to ALL your classes automatically.

                        </div>

                        

                        <div class="row">

                            <div class="col-md-6">

                                <div class="mb-3">

                                    <label class="form-label">Name <span class="text-danger">*</span></label>

                                    <input type="text" class="form-control" name="name" required>

                                </div>

                            </div>

                            <div class="col-md-6">

                                <div class="mb-3">

                                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>

                                    <input type="tel" class="form-control" name="phone" required>

                                </div>

                            </div>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Email (Optional)</label>

                            <input type="email" class="form-control" name="email">

                        </div>

                        

                        <div class="alert alert-warning">

                            <i class="fas fa-exclamation-triangle me-2"></i>

                            <strong>Note:</strong> If a contact with the same phone number already exists, it will be added to all classes instead of creating a duplicate.

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">

                            <i class="fas fa-user-plus me-1"></i>

                            Add to All Classes

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <!-- Hidden form for delete action -->

    <form id="deleteForm" method="POST" style="display: none;">

        <input type="hidden" name="action" value="delete">

        <input type="hidden" name="class_id" id="deleteClassId">

    </form>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>

        function deleteClass(classId, className) {

            if (confirm('Are you sure you want to delete the class "' + className + '"? This will remove all contacts from this class and cannot be undone.')) {

                document.getElementById('deleteClassId').value = classId;

                document.getElementById('deleteForm').submit();

            }

        }

        

        function toggleImportFields() {

            const importType = document.getElementById('importType').value;

            const csvFields = document.getElementById('csvFields');

            const vcfFields = document.getElementById('vcfFields');

            

            // Hide all fields first

            csvFields.style.display = 'none';

            vcfFields.style.display = 'none';

            

            // Show relevant fields

            if (importType === 'csv') {

                csvFields.style.display = 'block';

            } else if (importType === 'vcf') {

                vcfFields.style.display = 'block';

            }

        }

        

        function toggleClassOptions() {

            const existingClass = document.getElementById('existingClass');

            const newClass = document.getElementById('newClass');

            const existingClassSelection = document.getElementById('existingClassSelection');

            const newClassCreation = document.getElementById('newClassCreation');

            

            if (existingClass.checked) {

                existingClassSelection.style.display = 'block';

                newClassCreation.style.display = 'none';

            } else if (newClass.checked) {

                existingClassSelection.style.display = 'none';

                newClassCreation.style.display = 'block';

            }

        }

        

        function toggleAllContacts(classId) {

            const selectAllCheckbox = document.getElementById('selectAll' + classId);

            const contactCheckboxes = document.querySelectorAll('#manageContactsModal' + classId + ' .contact-checkbox');

            

            contactCheckboxes.forEach(checkbox => {

                checkbox.checked = selectAllCheckbox.checked;

            });

        }

        

        function submitBulkForm(action, classId) {

            const selectedContacts = document.querySelectorAll('#manageContactsModal' + classId + ' .contact-checkbox:checked');

            

            if (selectedContacts.length === 0) {

                alert('Please select at least one contact to perform this action.');

                return false;

            }

            

            let confirmMessage = '';

            switch(action) {

                case 'move':

                    confirmMessage = `Are you sure you want to move ${selectedContacts.length} contact(s) to the selected class?`;

                    break;

                case 'copy':

                    confirmMessage = `Are you sure you want to copy ${selectedContacts.length} contact(s) to the selected class?`;

                    break;

                case 'remove':

                    confirmMessage = `Are you sure you want to remove ${selectedContacts.length} contact(s) from this class?`;

                    break;

            }

            

            if (confirm(confirmMessage)) {

                // Add selected contact IDs to the form

                const form = document.getElementById('bulk' + action.charAt(0).toUpperCase() + action.slice(1) + 'Form' + classId);

                

                // Remove any existing contact_ids inputs

                const existingInputs = form.querySelectorAll('input[name="contact_ids[]"]');

                existingInputs.forEach(input => input.remove());

                

                // Add new contact_ids inputs for selected contacts

                selectedContacts.forEach(checkbox => {

                    const input = document.createElement('input');

                    input.type = 'hidden';

                    input.name = 'contact_ids[]';

                    input.value = checkbox.value;

                    form.appendChild(input);

                });

                

                return true;

            }

            

            return false;

        }

    </script>

</body>

</html>

