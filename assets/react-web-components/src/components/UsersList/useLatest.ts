import { useEffect, useRef } from "react";

/** 常に最新の値を指す ref（jQuery・document のイベントから今の props を読むため） */
export function useLatest<T>(value: T) {
  const ref = useRef(value);
  useEffect(() => {
    ref.current = value;
  });
  return ref;
}
