// Inside the <script> block at the end of admin_layout.php
console.log("JavaScript for sidebar toggle is running."); // Add this line

document.addEventListener('DOMContentLoaded', function() {
    console.log("DOM fully loaded. Setting up event listeners."); // Add this line
    const menuToggleBtn = document.getElementById('menuToggleBtn');
    const sidebar = document.getElementById('mainSidebar');
    const mainContent = document.getElementById('mainContentArea');

    if (menuToggleBtn && sidebar && mainContent) {
        console.log("All required elements found."); // Add this line
        menuToggleBtn.addEventListener('click', function() {
            console.log("Hamburger button clicked."); // Add this line
            sidebar.classList.toggle('collapsed');
            mainContent.classList.toggle('shifted');
        });
    } else {
        console.error("Required elements for sidebar toggle not found."); // Add this line
    }

    // Highlight active menu item
    const currentUri = window.location.pathname;
    document.querySelectorAll('.sidebar ul li a').forEach(link => {
        if (link.getAttribute('href') === currentUri ||
            (currentUri.startsWith('/admin/fees') && link.getAttribute('href') === '/admin/fees')) {
            link.classList.add('active');
        }
    });
});