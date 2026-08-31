<!-- app/Views/classes/index.php -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Class Management</span>
        <a href="/admin/classes/add" class="btn btn-sm btn-success">
            <i class="fas fa-plus me-1"></i> Add New Class
        </a>
    </div>
    <div class="card-body">
        <!-- Flash Messages -->
        <?php if ($message = \App\Core\Session::flash('message')): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error = \App\Core\Session::flash('error')): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>
 <div class="d-flex justify-content-start align-items-center border-bottom pb-3 mb-3">
            <strong class="me-3">View:</strong>
            <div class="btn-group" role="group">
                <a href="/admin/classes?status=active" class="btn btn-sm <?= ($currentFilter == 'active') ? 'btn-primary' : 'btn-outline-primary'; ?>">
                    Active Classes
                </a>
                <a href="/admin/classes?status=inactive" class="btn btn-sm <?= ($currentFilter == 'inactive') ? 'btn-primary' : 'btn-outline-primary'; ?>">
                    Inactive Classes
                </a>
                <a href="/admin/classes?status=all" class="btn btn-sm <?= ($currentFilter == 'all') ? 'btn-primary' : 'btn-outline-primary'; ?>">
                    All Classes
                </a>
            </div>
        </div>
        <?php if (empty($classes)): ?>
            <div class="alert alert-info">No classes have been created yet. <a href="/admin/classes/add">Add one now</a>.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Class Name</th>
                            <th>Periods Per Day</th>
                            <th>Weekdays</th>
                            <th>Status</th> 
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $allWeekdays = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
                        ?>
                        <?php foreach ($classes as $class): ?>
                            <tr>
                                <td><?= htmlspecialchars($class['name']); ?></td>
                                <td><?= htmlspecialchars($class['periods_per_day']); ?></td>
                                <td>
                                    <?php
                                        // Convert "1,2,5" into "Mon, Tue, Fri"
                                        $dayNumbers = explode(',', $class['weekdays']);
                                        $dayNames = array_map(function($num) use ($allWeekdays) {
                                            return $allWeekdays[(int)$num] ?? 'N/A';
                                        }, $dayNumbers);
                                        echo implode(', ', $dayNames);
                                    ?>
                                </td>
                                <td>
                                    <?php if ($class['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/admin/classes/edit/<?= $class['idClasses']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-edit me-1"></i> Edit
                                    </a>
                                    <!-- Optional: Add a delete button here with confirmation -->
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>