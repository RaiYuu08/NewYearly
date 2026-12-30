<?php
// includes/footer.php — shared footer.
// Include at the bottom of every page.
?>
</main>

<footer class="bg-light text-center text-muted py-3 mt-5">
    <div class="container">
        <small>&copy; <?= date('Y') ?> NewYearly — New Year's Eve party planner</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $root ?? '' ?>assets/js/app.js"></script>
</body>
</html>
