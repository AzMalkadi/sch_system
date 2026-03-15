<?php
/**
 * الفوتر الموحد مع دعم إخفاء القائمة
 * الإصدار: 7.6
 */
?>
        </div>
        <!-- نهاية container -->
    </main>

    <script>
        // ===== التحكم في إخفاء/إظهار القائمة =====
        function toggleNavBar() {
            window.location.href = '?toggle_sidebar=1';
        }

        // ===== التحكم في قائمة تبديل الأدوار =====
        function toggleRoleSwitcher() {
            const switcher = document.getElementById('roleSwitcher');
            if (switcher) {
                switcher.classList.toggle('show');
            }
        }

        // إغلاق قائمة الأدوار عند النقر خارجها
        document.addEventListener('click', function(event) {
            const switcher = document.getElementById('roleSwitcher');
            const roleElement = document.querySelector('.user-role');
            
            if (switcher && roleElement) {
                if (!roleElement.contains(event.target) && !switcher.contains(event.target)) {
                    switcher.classList.remove('show');
                }
            }
        });

        // إخفاء رسائل التنبيه بعد 5 ثوان
        setTimeout(function() {
            const messages = document.querySelectorAll('.message');
            messages.forEach(msg => {
                msg.style.transition = 'opacity 1s';
                msg.style.opacity = '0';
                setTimeout(() => msg.remove(), 1000);
            });
        }, 5000);

        // تأكيد قبل الحذف
        function confirmDelete(msg = 'هل أنت متأكد؟') {
            return confirm(msg);
        }

        // البحث في الجدول
        function searchTable(inputId, tableId) {
            const input = document.getElementById(inputId);
            if (!input) return;
            
            const filter = input.value.toLowerCase();
            const table = document.getElementById(tableId);
            if (!table) return;
            
            const rows = table.getElementsByTagName('tr');
            
            for (let i = 1; i < rows.length; i++) {
                const cells = rows[i].getElementsByTagName('td');
                let found = false;
                
                for (let j = 0; j < cells.length; j++) {
                    const cell = cells[j];
                    if (cell) {
                        const text = cell.textContent || cell.innerText;
                        if (text.toLowerCase().indexOf(filter) > -1) {
                            found = true;
                            break;
                        }
                    }
                }
                
                rows[i].style.display = found ? '' : 'none';
            }
        }
    </script>
</body>
</html>