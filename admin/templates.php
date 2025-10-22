<?php
/**
 * Message Templates Page
 * Manage message templates for quick sending
 */

require_once '../config/config.php';
requirePermission('manage_messages'); // Only admins with manage_messages permission can access

$database = new Database();
$conn = $database->getConnection();

// Set page variables
$page_title = 'Message Templates';
$page_description = 'Manage message templates for quick sending';

$message = '';
$error = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'add_template':
            $template_name = sanitizeInput($_POST['template_name']);
            $content = sanitizeInput($_POST['content']);
            $message_type = $_POST['message_type'] ?? 'text';
            
            // Check if template name already exists
            $query = "SELECT id FROM templates WHERE template_name = :name";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':name', $template_name);
            $stmt->execute();
            
            if ($stmt->fetch()) {
                $error = 'Template name already exists';
            } else {
                $query = "INSERT INTO templates (template_name, content, message_type, is_active) 
                         VALUES (:name, :content, :type, 1)";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':name', $template_name);
                $stmt->bindParam(':content', $content);
                $stmt->bindParam(':type', $message_type);
                
                if ($stmt->execute()) {
                    logActivity('Template Created', "New template created: {$template_name}", null, $_SESSION['user_id']);
                    $message = 'Template created successfully';
                } else {
                    $error = 'Failed to create template';
                }
            }
            break;
            
        case 'update_template':
            $template_id = $_POST['template_id'];
            $template_name = sanitizeInput($_POST['template_name']);
            $content = sanitizeInput($_POST['content']);
            $message_type = $_POST['message_type'] ?? 'text';
            $is_active = $_POST['is_active'] ?? 0;
            
            $query = "UPDATE templates SET template_name = :name, content = :content, 
                     message_type = :type, is_active = :active WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':name', $template_name);
            $stmt->bindParam(':content', $content);
            $stmt->bindParam(':type', $message_type);
            $stmt->bindParam(':active', $is_active);
            $stmt->bindParam(':id', $template_id);
            
            if ($stmt->execute()) {
                logActivity('Template Updated', "Template updated: {$template_name}", null, $_SESSION['user_id']);
                $message = 'Template updated successfully';
            } else {
                $error = 'Failed to update template';
            }
            break;
            
        case 'delete_template':
            $template_id = $_POST['template_id'];
            
            // Get template info before deletion
            $query = "SELECT template_name FROM templates WHERE id = :id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $template_id);
            $stmt->execute();
            $template_info = $stmt->fetch();
            
            if ($template_info) {
                $query = "DELETE FROM templates WHERE id = :id";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':id', $template_id);
                
                if ($stmt->execute()) {
                    logActivity('Template Deleted', "Template deleted: {$template_info['template_name']}", null, $_SESSION['user_id']);
                    $message = 'Template deleted successfully';
                } else {
                    $error = 'Failed to delete template';
                }
            } else {
                $error = 'Template not found';
            }
            break;
    }
}

// Get templates
$query = "SELECT * FROM templates ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$templates = $stmt->fetchAll();

// Include the template
include 'template.php';
?>

<!-- Page Content -->
<div class="page-content">
    <!-- Add Template Button -->
    <div class="mb-4">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTemplateModal">
            <i class="fas fa-plus me-2"></i>
            Add New Template
        </button>
    </div>

    <!-- Templates Grid -->
    <div class="row">
        <?php foreach ($templates as $template): ?>
            <div class="col-md-6 col-lg-4 mb-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">
                            <i class="fas fa-file-alt me-2"></i>
                            <?php echo htmlspecialchars($template['template_name']); ?>
                        </h6>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#" onclick="editTemplate(<?php echo $template['id']; ?>)">
                                    <i class="fas fa-edit me-2"></i>Edit
                                </a></li>
                                <li><a class="dropdown-item" href="#" onclick="copyTemplate(<?php echo $template['id']; ?>)">
                                    <i class="fas fa-copy me-2"></i>Copy
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="#" onclick="deleteTemplate(<?php echo $template['id']; ?>)">
                                    <i class="fas fa-trash me-2"></i>Delete
                                </a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="mb-2">
                            <span class="badge bg-<?php echo $template['is_active'] ? 'success' : 'secondary'; ?>">
                                <?php echo $template['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                            <span class="badge bg-info ms-1">
                                <?php echo ucfirst($template['message_type']); ?>
                            </span>
                        </div>
                        <p class="card-text">
                            <?php echo htmlspecialchars(substr($template['content'], 0, 100)); ?>
                            <?php if (strlen($template['content']) > 100): ?>
                                <span class="text-muted">...</span>
                            <?php endif; ?>
                        </p>
                        <small class="text-muted">
                            Created: <?php echo date('M j, Y', strtotime($template['created_at'])); ?>
                        </small>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (empty($templates)): ?>
        <div class="text-center py-5">
            <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
            <h5 class="text-muted">No templates found</h5>
            <p class="text-muted">Create your first message template to get started.</p>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTemplateModal">
                <i class="fas fa-plus me-2"></i>
                Create Template
            </button>
        </div>
    <?php endif; ?>
</div>

<!-- Add Template Modal -->
<div class="modal fade" id="addTemplateModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-plus me-2"></i>
                    Add New Template
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_template">
                    
                    <div class="mb-3">
                        <label class="form-label">Template Name</label>
                        <input type="text" class="form-control" name="template_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Message Type</label>
                        <select class="form-select" name="message_type">
                            <option value="text">Text Message</option>
                            <option value="image">Image</option>
                            <option value="video">Video</option>
                            <option value="audio">Audio</option>
                            <option value="document">Document</option>
                            <option value="link">Link</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Content</label>
                        <textarea class="form-control" name="content" rows="6" required 
                                  placeholder="Enter your message template content..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Template</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Template Modal -->
<div class="modal fade" id="editTemplateModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit me-2"></i>
                    Edit Template
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_template">
                    <input type="hidden" name="template_id" id="edit_template_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Template Name</label>
                        <input type="text" class="form-control" name="template_name" id="edit_template_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Message Type</label>
                        <select class="form-select" name="message_type" id="edit_message_type">
                            <option value="text">Text Message</option>
                            <option value="image">Image</option>
                            <option value="video">Video</option>
                            <option value="audio">Audio</option>
                            <option value="document">Document</option>
                            <option value="link">Link</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Content</label>
                        <textarea class="form-control" name="content" id="edit_content" rows="6" required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_active" id="edit_is_active" value="1">
                            <label class="form-check-label" for="edit_is_active">
                                Active Template
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Template</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteTemplateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Delete Template
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this template? This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="delete_template">
                    <input type="hidden" name="template_id" id="delete_template_id">
                    <button type="submit" class="btn btn-danger">Delete Template</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function editTemplate(templateId) {
    // Fetch template data and populate modal
    fetch('get_template.php?id=' + templateId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('edit_template_id').value = data.template.id;
                document.getElementById('edit_template_name').value = data.template.template_name;
                document.getElementById('edit_message_type').value = data.template.message_type;
                document.getElementById('edit_content').value = data.template.content;
                document.getElementById('edit_is_active').checked = data.template.is_active == 1;
                
                new bootstrap.Modal(document.getElementById('editTemplateModal')).show();
            } else {
                alert('Error loading template: ' + data.error);
            }
        })
        .catch(error => {
            alert('Error loading template: ' + error.message);
        });
}

function deleteTemplate(templateId) {
    document.getElementById('delete_template_id').value = templateId;
    new bootstrap.Modal(document.getElementById('deleteTemplateModal')).show();
}

function copyTemplate(templateId) {
    // Fetch template data and populate add modal
    fetch('get_template.php?id=' + templateId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.querySelector('#addTemplateModal input[name="template_name"]').value = 
                    data.template.template_name + ' (Copy)';
                document.querySelector('#addTemplateModal select[name="message_type"]').value = 
                    data.template.message_type;
                document.querySelector('#addTemplateModal textarea[name="content"]').value = 
                    data.template.content;
                
                new bootstrap.Modal(document.getElementById('addTemplateModal')).show();
            } else {
                alert('Error loading template: ' + data.error);
            }
        })
        .catch(error => {
            alert('Error loading template: ' + error.message);
        });
}
</script>

