            </div> <!-- End of mainContent -->
            
            <!-- Footer -->
            <footer class="footer mt-5 pt-4 border-top">
                <div class="row">
                    <div class="col-md-6">
                        <p class="text-muted">
                            &copy; <?php echo date('Y'); ?> Online Exam System. All rights reserved.
                        </p>
                    </div>
                    <div class="col-md-6 text-end">
                        <p class="text-muted">
                            Version 1.0.0 | 
                            <a href="privacy.php" class="text-decoration-none">Privacy Policy</a> | 
                            <a href="terms.php" class="text-decoration-none">Terms of Service</a>
                        </p>
                    </div>
                </div>
            </footer>
        </div> <!-- End of container-fluid -->
    </div> <!-- End of main-content -->

    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Custom JavaScript -->
    <script>
        // Refresh button functionality
        document.getElementById('refreshBtn')?.addEventListener('click', function() {
            location.reload();
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Update current time
        function updateTime() {
            const now = new Date();
            const timeElement = document.getElementById('currentTime');
            if (timeElement) {
                timeElement.textContent = now.toLocaleTimeString();
            }
        }
        setInterval(updateTime, 1000);
        
        // Handle active nav links
        document.addEventListener('DOMContentLoaded', function() {
            const currentPage = location.pathname.split('/').pop();
            const navLinks = document.querySelectorAll('.sidebar .nav-link');
            
            navLinks.forEach(link => {
                const linkPage = link.getAttribute('href').split('/').pop();
                if (linkPage === currentPage) {
                    link.classList.add('active');
                }
            });
        });
    </script>
</body>
</html>