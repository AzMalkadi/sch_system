def start_new_output_file(self):
        if self.current_file:
            self.current_file.close()
        
        file_name = f"part_{self.file_counter:02d}.txt"
        file_path = os.path.join(self.output_dir, file_name)
        
        self.current_file = open(file_path, 'w', encoding='utf-8')
        self.current_size = 0
        self.file_counter += 1
        
        header = f"# PHP Project Export - Part {self.file_counter-1}\n"
        header += f"# Date: {time.strftime('%Y-%m-%d %H:%M:%S')}\n\n"
        self.current_file.write(header)
        self.current_size += len(header.encode('utf-8'))
        print(f"📄 New output file: {file_name}")

    def write_php_to_output(self, file_path, root_path):
        try:
            with open(file_path, 'r', encoding='utf-8', errors='ignore') as f:
                content = f.read()
            
            header = self.get_file_header(file_path, root_path)
            footer = self.get_file_footer(file_path, root_path)
            
            full_block = header + content + footer
            block_size = len(full_block.encode('utf-8'))

            if block_size > self.max_file_size:
                print(f"⚠️ Skipping {os.path.basename(file_path)}: File alone exceeds part limit.")
                return False

            if self.current_file is None or (self.current_size + block_size) > self.max_file_size:
                self.start_new_output_file()

            self.current_file.write(full_block)
            self.current_size += block_size
            return True
        except Exception as e:
            print(f"❌ Error: {file_path} - {str(e)}")
            return False

    def convert(self, root_path):
        self.create_output_dir()
        php_files = []
        
        for root, dirs, files in os.walk(root_path):
            # Skip common unnecessary folders
            dirs[:] = [d for d in dirs if not d.startswith('.') and d not in ['vendor', 'node_modules', 'cache', self.output_dir]]
            for f in files:
                if f.endswith('.php'):
                    php_files.append(os.path.join(root, f))
        
        php_files.sort()
        print(f"🔍 Found {len(php_files)} PHP files. Processing...")
        
        for f_path in php_files:
            self.write_php_to_output(f_path, root_path)
            
        if self.current_file:
            self.current_file.close()
        print(f"\n✨ Done! Check '{self.output_dir}' folder.")

if __name__ == "__main__":
    current_dir = os.path.dirname(os.path.abspath(__file__))
    converter = PHPToTextConverter(max_file_size_mb=1) # 1MB is better for Gemini
    converter.convert(current_dir)
