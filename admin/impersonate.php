<?php
require_once '../config/config.php';
requirePermission('manage_senders');

$database = new Database();
$conn = $database->getConnection();

// Filters
$search = $_GET['search'] ?? '';

$where = [];
$params = [];
if ($search !== '') {
	$where[] = '(name LIKE :q OR email LIKE :q OR business_name LIKE :q)';
	$params[':q'] = "%{$search}%";
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$query = "SELECT id, name, email, business_name, active_status FROM senders {$whereSql} ORDER BY created_at DESC LIMIT 100";
$stmt = $conn->prepare($query);
foreach ($params as $k => $v) { $stmt->bindValue($k, $v); }
$stmt->execute();
$senders = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Impersonate Sender - <?php echo APP_NAME; ?></title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
	<div class="container-fluid">
		<div class="row">
			<?php include __DIR__ . '/includes/sidebar.php'; ?>
			<div class="col-md-9 col-lg-10">
				<div class="p-3 bg-white shadow-sm mb-3 d-flex justify-content-between align-items-center">
					<h5 class="mb-0"><i class="fas fa-user-secret me-2"></i>Impersonate Sender</h5>
					<form class="d-flex" method="get">
						<input type="text" class="form-control me-2" name="search" placeholder="Search name, email, business" value="<?php echo htmlspecialchars($search); ?>">
						<button class="btn btn-primary" type="submit"><i class="fas fa-search me-1"></i>Search</button>
					</form>
				</div>

				<div class="card m-3">
					<div class="card-body">
						<div class="table-responsive">
							<table class="table table-hover">
								<thead>
									<tr>
										<th>Name</th>
										<th>Email</th>
										<th>Business</th>
										<th>Status</th>
										<th>Action</th>
									</tr>
								</thead>
								<tbody>
									<?php if (empty($senders)): ?>
										<tr><td colspan="5" class="text-center text-muted">No senders found</td></tr>
									<?php else: ?>
										<?php foreach ($senders as $s): ?>
										<tr>
											<td><?php echo htmlspecialchars($s['name']); ?></td>
											<td><?php echo htmlspecialchars($s['email']); ?></td>
											<td><?php echo htmlspecialchars($s['business_name']); ?></td>
											<td>
												<span class="badge bg-<?php echo $s['active_status']==='active'?'success':'secondary'; ?>">
													<?php echo htmlspecialchars(ucfirst($s['active_status'])); ?>
												</span>
											</td>
											<td>
												<a class="btn btn-sm btn-outline-primary" href="impersonate_start.php?sender_id=<?php echo (int)$s['id']; ?>" onclick="return confirm('Login as this sender?')">
													<i class="fas fa-user-check me-1"></i>Login as
												</a>
											</td>
										</tr>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

