import * as React from "react"

import { cn } from "@/lib/utils"

function Textarea({ className, ...props }: React.ComponentProps<"textarea">) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        "placeholder:text-muted-foreground border-input flex min-h-14 w-full rounded-lg border bg-white px-3 py-1.5 text-base leading-5 transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:shadow-[0_0_0_3px_rgba(227,116,99,.25)] disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive md:text-sm",
        className
      )}
      {...props}
    />
  )
}

export { Textarea }
