#!/usr/bin/env python3
# -*- coding: utf-8 -*-

"""
PHP to Text Converter for DeepSeek - نسخة تعمل في نفس المجلد
"""

import os
import time
from pathlib import Path

class PHPToTextConverter:
    def __init__(self, max_file_size_mb=10, output_dir="converted"):
        """
        المحول الرئيسي
        
        Args:
            max_file_size_mb: الحجم الأقصى لكل ملف نصي بالميغابايت
            output_dir: المجلد الناتج
        """
        self.max_file_size = max_file_size_mb * 1024 * 1024  # تحويل إلى بايت
        self.output_dir = output_dir
        self.file_counter = 1
        self.current_file = None
        self.current_size = 0
        
    def create_output_dir(self):
        """إنشاء مجلد الإخراج إذا لم يكن موجوداً"""
        Path(self.output_dir).mkdir(parents=True, exist_ok=True)
        
    def create_map_file(self, root_path):
        """
        إنشاء ملف خريطة بكل الملفات الموجودة
        
        Args:
            root_path: المسار الجذري لمشروع PHP
        """
        map_file_path = os.path.join(self.output_dir, "00_file_map.txt")
        
        with open(map_file_path, 'w', encoding='utf-8') as map_file:
            map_file.write("=" * 80 + "\n")
            map_file.write("خريطة ملفات مشروع PHP\n")
            map_file.write(f"تاريخ الإنشاء: {time.strftime('%Y-%m-%d %H:%M:%S')}\n")
            map_file.write("=" * 80 + "\n\n")
            
            total_files = 0
            total_size = 0
            
            for root, dirs, files in os.walk(root_path):
                # تجاهل المجلدات المخفية والمجلدات الشائعة غير المرغوب فيها
                dirs[:] = [d for d in dirs if not d.startswith('.') and d not in ['node_modules', 'vendor', 'cache', 'converted']]
                
                for file in files:
                    if file.endswith('.php'):
                        file_path = os.path.join(root, file)
                        relative_path = os.path.relpath(file_path, root_path)
                        file_size = os.path.getsize(file_path)
                        
                        map_file.write(f"الملف: {relative_path}\n")
                        map_file.write(f"الحجم: {self.format_size(file_size)}\n")
                        map_file.write("-" * 40 + "\n")
                        
                        total_files += 1
                        total_size += file_size
            
            map_file.write("\n" + "=" * 80 + "\n")
            map_file.write(f"إجمالي الملفات: {total_files}\n")
            map_file.write(f"إجمالي الحجم: {self.format_size(total_size)}\n")
            map_file.write("=" * 80 + "\n")
        
        print(f"✅ تم إنشاء خريطة الملفات: {map_file_path}")
        return total_files
    
    def format_size(self, size_bytes):
        """تنسيق حجم الملف بطريقة مقروءة"""
        for unit in ['B', 'KB', 'MB', 'GB']:
            if size_bytes < 1024.0:
                return f"{size_bytes:.2f} {unit}"
            size_bytes /= 1024.0
        return f"{size_bytes:.2f} TB"
    
    def get_file_header(self, file_path, root_path):
        """إنشاء رأس الملف"""
        relative_path = os.path.relpath(file_path, root_path)
        file_size = os.path.getsize(file_path)
        
        header = "\n" + "=" * 80 + "\n"
        header += f"📁 الملف: {relative_path}\n"
        header += f"📊 الحجم: {self.format_size(file_size)}\n"
        header += f"⏰ التعديل: {time.ctime(os.path.getmtime(file_path))}\n"
        header += "=" * 80 + "\n\n"
        header += "```php\n"
        return header
    
    def get_file_footer(self):
        """إنشاء ذيل الملف"""
        return "\n```\n" + "=" * 80 + "\n"
    
    def start_new_output_file(self):
        """بدء ملف إخراج جديد"""
        if self.current_file:
            self.current_file.close()
        
        file_name = f"{self.file_counter:02d}_converted_php.txt"
        file_path = os.path.join(self.output_dir, file_name)
        
        self.current_file = open(file_path, 'w', encoding='utf-8')
        self.current_size = 0
        self.file_counter += 1
        
        # كتابة رأس الملف العام
        header = "=" * 80 + "\n"
        header += f"مجلد PHP المحول - الجزء {self.file_counter-1}\n"
        header += f"تاريخ الإنشاء: {time.strftime('%Y-%m-%d %H:%M:%S')}\n"
        header += f"الحد الأقصى للحجم: {self.max_file_size/1024/1024:.2f} MB\n"
        header += "=" * 80 + "\n\n"
        
        self.current_file.write(header)
        self.current_size += len(header.encode('utf-8'))
        
        print(f"📄 إنشاء ملف جديد: {file_name}")
    
    def write_php_file_to_output(self, file_path, root_path):
        """
        كتابة محتوى ملف PHP إلى ملف الإخراج مع مراعاة الحد الأقصى للحجم
        
        Returns:
            bool: True إذا تمت الكتابة بنجاح، False إذا تخطى الملف الحد الأقصى
        """
        try:
            # قراءة محتوى ملف PHP
            with open(file_path, 'r', encoding='utf-8') as php_file:
                content = php_file.read()
            
            # حساب حجم الملف مع الرأس والذيل
            header = self.get_file_header(file_path, root_path)
            footer = self.get_file_footer()
            
            header_size = len(header.encode('utf-8'))
            content_size = len(content.encode('utf-8'))
            footer_size = len(footer.encode('utf-8'))
            total_needed = header_size + content_size + footer_size
            
            # التحقق إذا كان الملف نفسه أكبر من الحد الأقصى
            if total_needed > self.max_file_size:
                print(f"⚠️  تحذير: الملف {os.path.basename(file_path)} حجمه كبير جداً ({self.format_size(content_size)})")
                print(f"   لا يمكن إضافته إلى أي ملف لأنه يتجاوز الحد الأقصى ({self.format_size(self.max_file_size)})")
                return False
            
            # التحقق من المساحة المتبقية في الملف الحالي
            if self.current_file is None or (self.current_size + total_needed) > self.max_file_size:
                self.start_new_output_file()
            
            # كتابة المحتوى
            self.current_file.write(header)
            self.current_file.write(content)
            self.current_file.write(footer)
            
            # تحديث الحجم الحالي
            self.current_size += total_needed
            
            print(f"  ✅ تمت إضافة: {os.path.basename(file_path)}")
            return True
            
        except UnicodeDecodeError:
            print(f"  ❌ خطأ في قراءة الملف (ترميز غير صحيح): {file_path}")
            return False
        except Exception as e:
            print(f"  ❌ خطأ في معالجة الملف {file_path}: {str(e)}")
            return False
    
    def convert_project(self, root_path):
        """
        تحويل مشروع PHP كامل
        
        Args:
            root_path: المسار الجذري للمشروع
        """
        print("=" * 60)
        print("🔄 بدء تحويل مشروع PHP إلى نصوص لـ DeepSeek")
        print("=" * 60)
        print(f"📁 المسار الحالي: {root_path}")
        print("=" * 60)
        
        self.create_output_dir()
        
        # إنشاء خريطة الملفات أولاً
        total_files = self.create_map_file(root_path)
        
        print(f"\n📊 تم العثور على {total_files} ملف PHP")
        print("🔄 بدء عملية التحويل...\n")
        
        # بدء أول ملف إخراج
        self.start_new_output_file()
        
        processed_files = 0
        skipped_files = 0
        
        # تجميع كل ملفات PHP
        php_files = []
        for root, dirs, files in os.walk(root_path):
            # تجاهل المجلدات غير المرغوب فيها
            dirs[:] = [d for d in dirs if not d.startswith('.') and d not in ['node_modules', 'vendor', 'cache', 'converted']]
            
            for file in files:
                if file.endswith('.php'):
                    php_files.append(os.path.join(root, file))
        
        # ترتيب الملفات أبجدياً
        php_files.sort()
        
        # معالجة كل ملف
        for file_path in php_files:
            success = self.write_php_file_to_output(file_path, root_path)
            if success:
                processed_files += 1
            else:
                skipped_files += 1
        
        # إغلاق آخر ملف
        if self.current_file:
            self.current_file.close()
        
        print("\n" + "=" * 60)
        print("✅ اكتمل التحويل!")
        print("=" * 60)
        print(f"📁 المجلد الناتج: {self.output_dir}")
        print(f"📊 إحصائيات:")
        print(f"   - إجمالي ملفات PHP: {total_files}")
        print(f"   - تمت معالجتها: {processed_files}")
        print(f"   - تم تخطيها: {skipped_files}")
        print(f"   - عدد الملفات النصية الناتجة: {self.file_counter - 1}")
        print("=" * 60)

# التشغيل المباشر - بدون الحاجة لكتابة المسار
if __name__ == "__main__":
    # المسار الحالي (نفس مسار ملف البايثون)
    current_directory = os.path.dirname(os.path.abspath(__file__))
    
    print(f"📂 سيتم تحويل جميع ملفات PHP في: {current_directory}")
    print("📂 سيتم حفظ الملفات المحولة في مجلد 'converted'\n")
    
    # التحقق من وجود مجلد المشروع
    if not os.path.exists(current_directory):
        print(f"❌ خطأ: المجلد {current_directory} غير موجود")
    else:
        # إنشاء المحول وتشغيله
        converter = PHPToTextConverter(
            max_file_size_mb=10,  # يمكنك تغيير هذا الرقم
            output_dir="converted_php_files"  # اسم مجلد الإخراج
        )
        
        converter.convert_project(current_directory)
        
        print(f"\n✨ تم الانتهاء! الملفات النصية موجودة في مجلد: converted_php_files")
