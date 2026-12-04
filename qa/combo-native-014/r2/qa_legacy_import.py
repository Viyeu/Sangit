from pathlib import Path
from importlib.util import spec_from_file_location, module_from_spec
spec=spec_from_file_location('original_qa_patch',Path(__file__).with_name('qa-legacy-patch.py'))
module=module_from_spec(spec);spec.loader.exec_module(module)
compile_source=module.compile_source
SOURCE_SHA=module.SOURCE_SHA
