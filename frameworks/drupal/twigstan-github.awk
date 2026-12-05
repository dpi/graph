# Prints TwigStan errors as GitHub annotations.
#
# TwigStan has no GitHub error format. TwigStan writes each error to the error
# output as a block of lines, with a blank line after the block: the message,
# then lines that start with an emoji. The 🔖 line has the error identifier,
# and the first 🌱 line has the template path and line, relative to
# frameworks/drupal. Each block with a 🌱 line is printed as an annotation, with
# the path from the repository root. Other text, such as the progress and the
# error count, is printed unchanged.
#
# Usage, from frameworks/drupal:
#   vendor/bin/twigstan --no-ansi 2>&1 >/dev/null | awk -f twigstan-github.awk

function flush() {
  if (message != "") {
    if (file == "") print message
    else {
      gsub(/%/, "%25", message); gsub(/\n/, "%0A", message)
      printf "::error file=%s,line=%s,title=%s::%s\n", file, line, (identifier != "" ? "twigstan: " identifier : "twigstan"), message
    }
  }
  message = ""; file = ""; line = ""; identifier = ""
}
/^$/ { flush(); next }
/^🔖 / { identifier = substr($0, index($0, " ") + 1); next }
/^🌱 / {
  if (file == "") {
    location = substr($0, index($0, " ") + 1)
    line = location; sub(/^.*:/, "", line)
    file = location; sub(/:[0-9]+$/, "", file)
    sub(/^(\.\.\/)+/, "", file)
    sub(/^web\/modules\/custom\/graph\//, "src/GraphModule/", file)
  }
  next
}
/^(💡|🐘|🎯|📝) / { next }
{ message = (message == "" ? $0 : message "\n" $0) }
END { flush() }
