<?php
// app/Views/payment_history/index.php

// Assume $filters, $paymentHistory, $availableSubscriptions are passed from controller
// $filters will contain 'startDate', 'endDate', 'studentQuery'
// $paymentHistory will be an array of payment records

use App\Core\View; // For rendering components like search

?>


<div class="card">
    <div class="card-header">
        Payment History
    </div>
    <div class="card-body">
        <h4 class="mb-4">Filter Payment History</h4>

        <!-- Filter Form -->
        <!-- Filters. Widths sum to 12 per row at each breakpoint. -->
        <form id="paymentHistoryFilterForm" action="/admin/payments/history" method="POST" class="filter-bar">
            <?= \App\Core\Csrf::field() ?>
            <div class="filter-field">
                <label for="startDatePicker" class="form-label">Start Date</label>
                <input type="date" class="form-control" id="startDatePicker" name="startDate" value="<?= htmlspecialchars($filters['startDate'] ?? ''); ?>">
            </div>
            <div class="filter-field">
                <label for="endDatePicker" class="form-label">End Date</label>
                <input type="date" class="form-control" id="endDatePicker" name="endDate" value="<?= htmlspecialchars($filters['endDate'] ?? ''); ?>">
            </div>

            <!-- Student Search Filter -->
            <div class="filter-field filter-field--wide">
                <label for="studentSearchInput" class="form-label">Search Student</label>
                <input type="text" class="form-control" id="studentSearchInput" name="studentQuery"
                       placeholder="GR, name, parent, phone or reference"
                       value="<?= htmlspecialchars($filters['studentQuery'] ?? ''); ?>" autocomplete="off">
                <div id="searchSuggestions" class="list-group mt-1" style="display:none; position:absolute; z-index:1000; width:100%; max-height:200px; overflow-y:auto; background:#fff; border:1px solid #ccc;">
                    <!-- Suggestions will load here -->
                </div>
            </div>

            <div class="filter-field">
                <label for="methodFilter" class="form-label">Payment Method</label>
                <select class="form-select" id="methodFilter" name="method">
                    <option value="">All methods</option>
                    <?php foreach (($methodOptions ?? []) as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value); ?>"
                            <?= ($filters['method'] ?? '') === $value ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary filter-btn-align">
                    <i class="fas fa-filter me-1"></i>Filter Data
                </button>
                <a href="/admin/payments/history?reset=1" class="btn btn-secondary filter-btn-align">
                    <i class="fas fa-times me-1"></i>Clear Filters
                </a>
            </div>
        </form>

        <hr class="my-4">

        <h4>Payment Records</h4>
        <?php if (isset($error)): // Display errors from controller ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php elseif (isset($warning)): // Display warnings ?>
            <div class="alert alert-warning"><?= htmlspecialchars($warning); ?></div>
        <?php elseif (isset($message)): // Display success messages ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <?php if (empty($paymentHistory)): ?>
            <p class="text-muted">No payment records found for the selected criteria.</p>
         <?php else: ?>
            <!-- Totals describe every match, not just the rows on this page. -->
            <div class="alert alert-info d-flex flex-column flex-md-row justify-content-between gap-2">
                <div>
                    <strong><?= number_format((int)($totalRecords ?? 0)); ?></strong> payment<?= (int)($totalRecords ?? 0) === 1 ? '' : 's'; ?> found
                    <?php if (!empty($paginator) && (int)($totalRecords ?? 0) > count($paymentHistory)): ?>
                        <span class="text-muted ms-1">
                            (showing <?= count($paymentHistory); ?> on this page)
                        </span>
                    <?php endif; ?>
                </div>
                <div>
                    Total value:
                    <strong><?= APP_CURRENCY_SYMBOL . number_format((float)($totalAmount ?? 0), 2); ?></strong>
                    <span class="text-muted ms-1">across all matching payments</span>
                </div>
            </div>
         <?php endif; ?>

         <?php if (!empty($paymentHistory)): ?>
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle" id="paymentHistoryTable">
                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Date</th>
                            <th>Student GR</th>
                            <th>Student Name</th>
                            <th>Parent Name</th>
                            <th>Paid As</th>
                            <th>Month</th>
                            <th>Year</th>
                            <th class="text-end">Amount</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th class="no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentHistory as $payment): ?>
                            <!-- Add data-amount attribute to the row -->
                            <tr class="payment-row"
                                data-payment-method="<?= htmlspecialchars(strtolower($payment['method'] ?? '')); ?>"
                                data-amount="<?= htmlspecialchars($payment['amount'] ?? '0'); ?>">
                                <td><?= htmlspecialchars($payment['idPayment'] ?? ''); ?></td>
                                <td><?= date('Y-m-d', strtotime($payment['payment_date'] ?? 'now')); ?></td>
                                <td><?= htmlspecialchars($payment['gRNumber'] ?? ''); ?></td>
                                <td><?= htmlspecialchars($payment['student_name'] ?? ''); ?></td>
                                <td><?= htmlspecialchars($payment['parent_name'] ?? ''); ?></td>
                                <td><?= htmlspecialchars(($payment['payment_type'] == 'subscription'?$payment['subscription_name']: (ucfirst((str_replace('_'," ", $payment['payment_type'])))))); ?></td>
                                <td><?= $payment['month'] ? date('F', mktime(0, 0, 0, $payment['month'], 10)) : 'N-A'; ?></td>
                                <td><?= htmlspecialchars($payment['year'] ?? ''); ?></td>
                                <td class="text-end amount-cell"><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'] ?? 0, 2); ?></td>
                                <td><?= ucfirst($payment['method'] ?? ''); ?></td>
                                <td><?= htmlspecialchars($payment['payment_reference'] ?? ''); ?></td>
                                <td class="no-print">
                                    <a href="/admin/fees/receipt/<?= htmlspecialchars($payment['idPayment'] ?? ''); ?>" class="btn btn-sm btn-info me-1">Receipt</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <!-- *** NEW: Table Footer for Totals *** -->
                    <tfoot class="table-group-divider">
                        <tr>
                            <td colspan="8" class="text-end fw-bold">Displayed Total:</td>
                            <td id="displayedTotalAmount" class="text-end fw-bold">
                                <!-- This will be populated by JavaScript -->
                            </td>
                            <td colspan="3"></td> <!-- Empty cells to align with headers -->
                        </tr>
                    </tfoot>
                    <!-- *** END NEW *** -->
                </table>
            </div>

            <?php if (!empty($paginator)): ?>
                <div class="mt-3"><?= $paginator->renderControls(); ?></div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Download Excel Button -->
        <div class="mt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">
                The export contains every matching payment, not only the page shown above.
            </span>
            <a href="/admin/payments/history/download" class="btn btn-success" id="downloadExcelBtn">
                <i class="fas fa-file-excel me-1"></i>Download as Excel
            </a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Payment History Filter Logic ---
    const searchInput = document.getElementById('studentSearchInput');
    const suggestionsContainer = document.getElementById('searchSuggestions');
    const startDateInput = document.getElementById('startDatePicker');
    const endDateInput = document.getElementById('endDatePicker');
    const filterForm = document.getElementById('paymentHistoryFilterForm');
    let suggestionTimeout;

    // Function to display suggestions
    function displaySuggestions(suggestions) {
        suggestionsContainer.innerHTML = '';
        if (suggestions && suggestions.length > 0) {
            suggestions.forEach(student => {
                const suggestionItem = document.createElement('a');
                suggestionItem.href = '#';
                suggestionItem.className = 'list-group-item list-group-item-action';
                suggestionItem.textContent = `${student.name} (GR: ${student.gRNumber}, Phone: ${student.phone || 'N/A'})`;
                suggestionItem.dataset.gr = student.gRNumber;

                suggestionItem.addEventListener('click', function(e) {
                    e.preventDefault();
                    searchInput.value = student.gRNumber; // Fill input with GR number
                    // We don't need hidden fields here as the form submits the search input directly
                    suggestionsContainer.style.display = 'none';
                });
                suggestionsContainer.appendChild(suggestionItem);
            });
            suggestionsContainer.style.display = 'block';
        } else {
            suggestionsContainer.style.display = 'none';
        }
    }

    // Function to fetch suggestions
    function fetchSuggestions(query) {
        if (query.length < 2) {
            suggestionsContainer.style.display = 'none';
            return;
        }
        fetch('/admin/fees/suggest?q=' + encodeURIComponent(query)) // Use the existing suggest endpoint
            .then(response => response.json())
            .then(data => {
                displaySuggestions(data);
            })
            .catch(error => {
                console.error('Error fetching suggestions:', error);
                suggestionsContainer.style.display = 'none';
            });
    }

    // Event listener for input changes (debounced)
    searchInput.addEventListener('input', function() {
        clearTimeout(suggestionTimeout);
        suggestionTimeout = setTimeout(() => {
            fetchSuggestions(this.value);
        }, 300);
    });

    // Hide suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!suggestionsContainer.contains(e.target) && !searchInput.contains(e.target)) {
            suggestionsContainer.style.display = 'none';
        }
    });

    // Simple example for native date input values
    if (!startDateInput.value) {
        startDateInput.value = "<?= htmlspecialchars($filters['startDate'] ?? date('Y-m-d', strtotime('first day of this month'))); ?>";
    }
    if (!endDateInput.value) {
        endDatePicker.value = "<?= htmlspecialchars($filters['endDate'] ?? date('Y-m-d')); ?>";
    }

 

     // --- Frontend Payment Type Filter Logic ---
    const paymentTypeFilter = document.getElementById('paymentTypeFilter');
    const paymentTable = document.getElementById('paymentHistoryTable');
    const displayedTotalAmountCell = document.getElementById('displayedTotalAmount');

    // Function to calculate and update the total based on visible rows
    function updateDisplayedTotal() {
        if (!paymentTable || !displayedTotalAmountCell) return;

        let total = 0;
        const visibleRows = paymentTable.querySelectorAll('tbody tr.payment-row');

        visibleRows.forEach(row => {
            // Check if the row is currently visible
            if (row.style.display !== 'none') {
                const amount = parseFloat(row.getAttribute('data-amount'));
                if (!isNaN(amount)) {
                    total += amount;
                }
            }
        });

        // Format and display the total
        const currencySymbol = '<?= APP_CURRENCY_SYMBOL; ?>';
        displayedTotalAmountCell.textContent = currencySymbol + total.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    if (paymentTypeFilter && paymentTable) {
        paymentTypeFilter.addEventListener('change', function() {
            const selectedMethod = this.value;
            const tableRows = paymentTable.querySelectorAll('tbody tr.payment-row');

            tableRows.forEach(row => {
                const rowMethod = row.getAttribute('data-payment-method');
                if (selectedMethod === 'all' || rowMethod === selectedMethod) {
                    row.style.display = ''; // Show row
                } else {
                    row.style.display = 'none'; // Hide row
                }
            });

            // After filtering, update the total
            updateDisplayedTotal();
        });
    }

    // --- Initial Calculation on Page Load ---
    updateDisplayedTotal();

    const downloadBtn = document.getElementById('downloadExcelBtn');

    function updateDownloadLink() {
        if (!downloadBtn) return;

        const startDate = startDateInput.value;
        const endDate = endDateInput.value;
        const studentQuery = studentSearchInput.value;

        // Build the query string for the download URL
        const queryParams = new URLSearchParams();
        if (startDate) queryParams.append('startDate', startDate);
        if (endDate) queryParams.append('endDate', endDate);
        if (studentQuery) queryParams.append('studentQuery', studentQuery);

        // Update the href of the download button
        downloadBtn.href = '/admin/payments/history/download?' + queryParams.toString();
        console.log(downloadBtn.href);
    }

    // Update the link whenever a server-side filter value changes
    if (startDateInput) startDateInput.addEventListener('change', updateDownloadLink);
    if (endDateInput) endDateInput.addEventListener('change', updateDownloadLink);
    if (studentSearchInput) studentSearchInput.addEventListener('input', updateDownloadLink);

    // --- Initial Update on Page Load ---
    updateDownloadLink();

});
</script>

<style>
/* Basic styling for search suggestions */
#searchSuggestions {
    border: 1px solid #ccc;
    border-radius: 0.375rem; /* Match Bootstrap's border-radius */
    max-height: 200px;
    overflow-y: auto;
    background-color: white;
    position: absolute;
    z-index: 1000;
    width: calc(100% - 30px); /* Adjust based on card padding */
    box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,.075);
}
#searchSuggestions .list-group-item {
    border: none;
    border-bottom: 1px solid #eee;
    padding: 0.75rem 1rem;
    cursor: pointer;
}
#searchSuggestions .list-group-item:last-child {
    border-bottom: none;
}
#searchSuggestions .list-group-item:hover {
    background-color: #e9ecef;
}

/* Ensure date picker inputs look good */
.form-control[type="date"] {
    cursor: pointer;
}
</style>