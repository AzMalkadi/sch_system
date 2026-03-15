import os

# --- full_project_extractor_v2.py ---

def generate_tree(path, indent=""):
    """دالة لإنشاء خارطة شجرية للمجلدات والملفات"""
    tree_str = ""
    items = sorted(os.listdir(path))
    for i, item in enumerate(items):
        if item == "complete_project_output.txt": continue # تخطي ملف المخرجات
        
        is_last = (i == len(items) - 1)
        prefix = "└── " if is_last else "├── "
        tree_str += f"{indent}{prefix}{item}\n"
        
        full_path = os.path.join(path, item)
        if os.path.isdir(full_path):
            extension = "    " if is_last else "│   "
            tree_str += generate_tree(full_path, indent + extension)
    return tree_str

def extract_project_with_map(root_dir, output_file="complete_project_output.txt"):
    with open(output_file, 'w', encoding='utf-8', errors='ignore') as outfile:
        # 1. إنشاء وكتابة خارطة المشروع في البداية
        outfile.write("============================================================\n")
        outfile.write("PROJECT MAP (DIRECTORY STRUCTURE)\n")
        outfile.write("============================================================\n")
        outfile.write(f"Project Root: {os.path.abspath(root_dir)}\n")
        outfile.write(generate_tree(root_dir))
        outfile.write("============================================================\n\n\n")

        # 2. استخراج الأكواد مع التعليقات
        for root, dirs, files in os.walk(root_dir):
            for file in files:
                if file == output_file: continue
                
                file_path = os.path.join(root, file)
                rel_path = os.path.relpath(file_path, root_dir)

                try:
                    with open(file_path, 'r', encoding='utf-8', errors='ignore') as infile:
                        content = infile.read()
                        
                        # تعليق البداية باسم الملف
                        outfile.write(f"\n/* START OF FILE: {rel_path} */\n")
                        outfile.write("-" * 40 + "\n\n")
                        
                        outfile.write(content)
                        
                        # تعليق النهاية باسم الملف
                        outfile.write(f"\n\n" + "-" * 40 + "\n")
                        outfile.write(f"/* END OF FILE: {rel_path} */\n")
                        outfile.write("=" * 60 + "\n")
                        
                        print(f"تمت إضافة: {rel_path}")
                except Exception as e:
                    print(f"فشل قراءة {rel_path}: {e}")

    print(f"\nتم الانتهاء! الملف الناتج هو: {output_file}")

# تشغيل السكربت على المجلد الحالي
if __name__ == "__main__":
    extract_project_with_map(".")

# --- full_project_extractor_v2.py ---