<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        Staff / Teacher Management
        <a href="/admin/staff/add" class="btn btn-sm btn-success">
            <i class="fas fa-plus me-1"></i> Add New Staff
        </a>
    </div>
    <div class="card-body">
        <!-- Flash Messages -->
        <?php if ($message = \App\Core\Session::flash('message')): ?>
            <div class="alert alert-success"><?= $message; ?></div>
        <?php endif; ?>
        <?php if ($error = \App\Core\Session::flash('error')): ?>
            <div class="alert alert-danger"><?= $error; ?></div>
        <?php endif; ?>
<div class="row g-3 align-items-center border-bottom pb-3 mb-3">
            <!-- Status Filter Buttons -->
            <div class="col-md-auto">
                <div class="btn-group" role="group">
                    <a href="/admin/staff?status=active&query=<?= urlencode($filters['query']); ?>" class="btn btn-sm <?= ($filters['status'] == 'active') ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        Active
                    </a>
                    <a href="/admin/staff?status=terminated&query=<?= urlencode($filters['query']); ?>" class="btn btn-sm <?= ($filters['status'] == 'terminated') ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        Terminated
                    </a>
                    <a href="/admin/staff?status=all&query=<?= urlencode($filters['query']); ?>" class="btn btn-sm <?= ($filters['status'] == 'all') ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        All
                    </a>
                </div>
            </div>
            <!-- Search Form -->
            <div class="col-md-5 ms-auto">
                <form action="/admin/staff" method="GET">
                    <input type="hidden" name="status" value="<?= htmlspecialchars($filters['status']); ?>">
                    <div class="input-group">
                        <input type="search" name="query" class="form-control form-control-sm m-0 h-100 " placeholder="Search by name, email, phone, CPR..." value="<?= htmlspecialchars($filters['query']); ?>">
                        <button class="btn btn-sm btn-outline-secondary" type="submit">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Assigned Classes</th>
                        <th>Teaches</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($staffList as $staff): ?>
                        <tr>
                            <td><?= htmlspecialchars($staff['name']); ?></td>
                            <td><?= htmlspecialchars($staff['email']?? 'N/A'); ?></td>
                            <td><?= htmlspecialchars($staff['phone']?? 'N/A'); ?></td>
                            <td><?= htmlspecialchars($staff['assigned_classes'] ?? '—'); ?></td>
                            <td class="small text-muted">
                                <?php /* Derived from the timetable — never stored, so it
                                         cannot disagree with what they are timetabled for. */ ?>
                                <?= htmlspecialchars($staff['teaches'] ?? '') ?: '<span class="text-muted">Not timetabled</span>'; ?>
                            </td>
                            <td>
                                <?php if ($staff['status'] == 'active'): ?>
                                    <span class="badge bg-success"><?= htmlspecialchars($staff['status'] ?? 'Error!'); ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($staff['status'] ?? 'N/A'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                    <!-- *** NEW: BOOTSTRAP DROPDOWN FOR ACTIONS *** -->
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <!-- Edit Action -->
                                            <li>
                                                <a class="dropdown-item" href="/admin/staff/edit/<?= $staff['idStaff']; ?>">
                                                    <i class="fas fa-edit me-2"></i>Edit Profile
                                                </a>
                                            </li>

                                            <!-- Conditional "Create Login" Action -->
                                            <?php if (empty($staff['admin_id'])): ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form action="/admin/staff/create-login" method="POST" class="d-inline" onsubmit="return confirm('Create a teacher portal login for this staff member? A welcome email with a password setup link will be sent to their email address.');">
        <?= \App\Core\Csrf::field() ?>
                                                        <input type="hidden" name="idStaff" value="<?= $staff['idStaff']; ?>">
                                                        <button type="submit" class="dropdown-item text-success">
                                                            <i class="fas fa-user-plus me-2"></i>Create Login
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php else: ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <?php // Mail gets lost and the setup link expires; without this the only
                                                          // remedy was deleting and recreating the account. ?>
                                                    <form action="/admin/staff/resend-welcome" method="POST" class="d-inline" onsubmit="return confirm('Send a new password setup link to <?= htmlspecialchars($staff['email'] ?? '', ENT_QUOTES); ?>?');">
                                                        <?= \App\Core\Csrf::field() ?>
                                                        <input type="hidden" name="idStaff" value="<?= $staff['idStaff']; ?>">
                                                        <button type="submit" class="dropdown-item text-primary">
                                                            <i class="fas fa-envelope me-2"></i>Resend Welcome Email
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>

                                            <?php if (!empty($staff['admin_id']) && \App\Core\Session::get('is_super_admin')): ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <a class="dropdown-item text-info" href="/admin/staff/login-as/<?= $staff['idStaff']; ?>" onclick="return confirm('Switch to teacher portal as <?= htmlspecialchars($staff['name'], ENT_QUOTES); ?>?');">
                                                        <i class="fas fa-sign-in-alt me-2"></i>Login As Teacher
                                                    </a>
                                                </li>
                                            <?php endif; ?>

                                            <!-- Optional: Add a "Delete" action here in the future -->
                                            <!--
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <button type="button" class="dropdown-item text-danger">
                                                    <i class="fas fa-trash-alt me-2"></i>Delete Staff
                                                </button>
                                            </li>
                                            -->
                                        </ul>
                                    </div>
                                    <!-- *** END DROPDOWN *** -->
                                </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>