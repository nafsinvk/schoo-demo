<div class="card">
    <div class="card-header">
        Find Student for Fee Payment
    </div>
    <div class="card-body">

        <!-- The controller has always passed these; without them a failed lookup bounced
             back here with no explanation at all. -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($warning)): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <i class="fas fa-triangle-exclamation me-2"></i><?= htmlspecialchars($warning); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <p>Enter the student's GR Number, Phone, or Name to search and record payments.</p>
<form action="/admin/fees/search" method="POST" class="row g-3 align-items-center">
        <?= \App\Core\Csrf::field() ?>
        <div class="mb-3">
            <label for="studentSearchInput" class="form-label">Search Student (GR, Phone, or Name)</label>
            <input type="text" class="form-control form-control-lg" id="studentSearchInput" name="studentSearchInput" placeholder="Type to search..." required autocomplete="off">
            <!-- This div will hold the search suggestions -->
            <div id="searchSuggestions" class="list-group mt-2" style="display: none; position: absolute; z-index: 1000; width: calc(100% - 45px); /* Adjust width based on card padding */ max-height: 200px; overflow-y: auto; background-color: white;">
                <!-- Suggestions will be loaded here -->
            </div>
        </div>
        <!-- This hidden input will store the selected student's GR Number -->
        <input type="hidden" id="selectedStudentGR" name="gr_number">
        <!-- Optional: Store student ID if needed elsewhere -->
        <input type="hidden" id="selectedStudentId" name="selectedStudentId">

        <!-- The search form will be submitted via JavaScript -->
        <button type="submit" class="btn btn-primary btn-lg w-100 mt-3" id="searchButton" disabled>View Student Fees</button>
</form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('studentSearchInput');
    const suggestionsContainer = document.getElementById('searchSuggestions');
    const selectedStudentGRInput = document.getElementById('selectedStudentGR');
    const selectedStudentIdInput = document.getElementById('selectedStudentId');
    const searchButton = document.getElementById('searchButton');
    let suggestionTimeout; // To debounce input

    // Function to display suggestions
function displaySuggestions(suggestions) {
    suggestionsContainer.innerHTML = ''; // Clear previous suggestions
    if (suggestions && suggestions.length > 0) {
        suggestions.forEach(student => {
            const suggestionItem = document.createElement('a');
            suggestionItem.href = '#';
            suggestionItem.className = 'list-group-item list-group-item-action';
            // Display student name, GR, and parent phone
            suggestionItem.textContent = `${student.name} (GR: ${student.gRNumber}, Phone: ${student.phone || 'N/A'})`;
            suggestionItem.dataset.gr = student.gRNumber;
            suggestionItem.dataset.studentId = student.idStudent;

            suggestionItem.addEventListener('click', function(e) {
                e.preventDefault();
                searchInput.value = student.gRNumber; // Pre-fill input with GR number
                selectedStudentGRInput.value = student.gRNumber; // Store GR in hidden field
                selectedStudentIdInput.value = student.idStudent; // Store ID
                suggestionsContainer.style.display = 'none';
                searchButton.disabled = false;
            });
            suggestionsContainer.appendChild(suggestionItem);
        });
        suggestionsContainer.style.display = 'block';
    } else {
        suggestionsContainer.style.display = 'none';
    }
}

    // Function to fetch suggestions from the server
    function fetchSuggestions(query) {
        if (query.length < 2) { // Minimum characters to trigger search
            suggestionsContainer.style.display = 'none';
            return;
        }

        // Use fetch API to send request to a new backend endpoint
        fetch('/admin/fees/suggest?q=' + encodeURIComponent(query))
            .then(response => response.json())
            .then(data => {
                displaySuggestions(data);
            })
            .catch(error => {
                console.error('Error fetching suggestions:', error);
                suggestionsContainer.style.display = 'none';
            });
    }

    // Event listener for input changes
    searchInput.addEventListener('input', function() {
        clearTimeout(suggestionTimeout); // Clear previous timeout
        suggestionTimeout = setTimeout(() => {
            fetchSuggestions(this.value);
        }, 300); // Debounce: wait 300ms after typing stops
    });

    // Hide suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!suggestionsContainer.contains(e.target) && !searchInput.contains(e.target)) {
            suggestionsContainer.style.display = 'none';
        }
    });

    // Handle form submission (using the button)
    searchButton.addEventListener('click', function(e) {
        const id = selectedStudentIdInput.value;
        const gr = selectedStudentGRInput.value;

        if (id) {
            // /admin/fees/student/{id} is keyed on the internal student id, not the GR
            // number. Sending the GR here is what produced "Student not found" for every
            // search. preventDefault stops the form POST from racing this navigation.
            e.preventDefault();
            window.location.href = `/admin/fees/student/${encodeURIComponent(id)}`;
        } else if (!gr) {
            e.preventDefault();
            alert('Please select a student from the suggestions.');
        }
        // With a GR but no id, let the form POST through: the server resolves the GR.
    });
});
</script>

<style>
/* Add some basic styling for suggestions */
#searchSuggestions .list-group-item:hover {
    background-color: #e9ecef; /* Subtle hover effect */
    cursor: pointer;
}
</style>