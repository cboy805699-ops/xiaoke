# -*- coding: utf-8 -*-
"""读图工具：对本地图片做离线 OCR，输出识别到的文字（按行）。
用法：python qa_probe/ocr_read.py <图片路径> [更多图片路径...]
"""
import sys
from rapidocr_onnxruntime import RapidOCR

ocr = RapidOCR()

for path in sys.argv[1:]:
    print(f'===== {path} =====')
    try:
        result, _ = ocr(path)
        if not result:
            print('（未识别到文字）')
            continue
        for box, text, score in result:
            y = int(box[0][1])
            x = int(box[0][0])
            print(f'({x:>5},{y:>5}) {text}')
    except Exception as e:
        print(f'识别失败: {e}')
