        </div>
    </div>
</div>

<!-- Sidebar Overlay (mobile only) -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
function toggleSidebar() {
    var sidebar = document.getElementById('mainSidebar');
    var overlay = document.getElementById('sidebarOverlay');
    if (sidebar) {
        sidebar.classList.toggle('show');
    }
    if (overlay) {
        overlay.classList.toggle('show');
    }
}

// Close sidebar when clicking outside (mobile only)
document.addEventListener('click', function(e) {
    var sidebar = document.getElementById('mainSidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var btn = document.querySelector('.mobile-menu-btn');
    if (!sidebar) return;
    if (window.innerWidth <= 768) {
        if (!sidebar.contains(e.target) && !(btn && btn.contains(e.target))) {
            sidebar.classList.remove('show');
            if (overlay) overlay.classList.remove('show');
        }
    }
});

// Close sidebar on resize to desktop
window.addEventListener('resize', function() {
    var sidebar = document.getElementById('mainSidebar');
    var overlay = document.getElementById('sidebarOverlay');
    if (window.innerWidth > 768) {
        if (sidebar) sidebar.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
    }
});
</script>
</body>
</html>